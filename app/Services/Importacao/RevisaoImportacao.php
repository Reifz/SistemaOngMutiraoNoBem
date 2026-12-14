<?php

namespace App\Services\Importacao;

use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RevisaoImportacao
{
    private const DIRECTORY = 'importacoes/revisoes';

    public function criar(UploadedFile $file, int $year, string $period, User $admin): string
    {
        $this->autorizar($admin);
        $book = app(LeitorFichaExcel::class)->ler($file->getRealPath());
        try {
            $data = app(MapeadorFicha::class)->mapear($book, true);
        } finally {
            $book->disconnectWorksheets();
        }
        $token = bin2hex(random_bytes(32));
        $review = ['usuario_id' => $admin->id, 'expira_em' => now()->addHours(24)->timestamp,
            'arquivo' => $file->getClientOriginalName(), 'ano_letivo_id' => $year, 'periodo' => $period,
            'data' => $data, 'criado_em' => now()->toIso8601String()];
        $disk = Storage::disk('local');
        try {
            if (! $file->storeAs(self::DIRECTORY, $token.'.xlsx', 'local')) {
                throw new \RuntimeException('Falha ao preservar arquivo para revisão.');
            }
            $this->salvar($token, $review);
        } catch (\Throwable $e) {
            $disk->delete([self::DIRECTORY.'/'.$token.'.xlsx', self::DIRECTORY.'/'.$token.'.json']);
            throw $e;
        }
        return $token;
    }

    public function consultar(string $token, User $admin): array
    {
        $this->autorizar($admin);
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $token), 404);
        $disk = Storage::disk('local');
        $path = self::DIRECTORY.'/'.$token.'.json';
        abort_unless($disk->exists($path), 404);
        $review = json_decode(Crypt::decryptString($disk->get($path)), true, 512, JSON_THROW_ON_ERROR);
        abort_unless($review['usuario_id'] === $admin->id, 403);
        abort_if($review['expira_em'] <= now()->timestamp, 410, 'Revisão expirada. Envie a ficha novamente.');
        abort_if(! empty($review['cancelada']), 410, 'Revisão cancelada.');
        return $review;
    }

    public function confirmar(string $token, User $admin, array $decisions, bool $pending): array
    {
        return $this->exclusivo($token, $admin, function ($review) use ($token, $admin, $decisions, $pending) {
            // The deterministic original path also recovers a commit followed by an interrupted receipt write.
            $existing = Crianca::where('anexo_excel_matricula', 'importacoes/criancas/'.$token.'.xlsx')->first();
            if ($existing) {
                return ['crianca' => $existing, 'avisos' => $existing->dados_importacao['avisos'] ?? []];
            }
            abort_if(isset($review['confirmada_id']), 410, 'Cadastro já confirmado e posteriormente excluído.');
            $data = $review['data'];
            $history = [];
            $omitted = [];
            foreach ($data['issues'] as $id => $issue) {
                $decision = $decisions[$id] ?? [];
                $action = $decision['acao'] ?? null;
                if (! in_array($action, ['aceitar', 'corrigir', 'pendente'], true)
                    || ($action === 'pendente' && $issue['obrigatorio'])
                    || ($action === 'aceitar' && $issue['sugestao'] === null)
                    || ($issue['tipo'] === 'omission' && $action === 'pendente')) {
                    throw ValidationException::withMessages(["decisoes.$id" => $issue['origem'].': escolha uma decisão válida.']);
                }
                $value = match ($action) {
                    'aceitar' => $issue['sugestao'], 'corrigir' => $decision['valor'] ?? null, default => null,
                };
                if ($issue['tipo'] === 'omission' && $action === 'aceitar') {
                    $omitted[] = explode('.', $issue['campo'])[1];
                    $value = null;
                } elseif ($value !== null || $action === 'corrigir') {
                    $value = $this->validarValor($value, $issue, $id);
                }
                Arr::set($data, $issue['campo'], $value);
                $history[] = $issue + ['acao' => $action, 'adotado' => $value, 'usuario_id' => $admin->id, 'data' => now()->toIso8601String()];
            }
            foreach ($omitted as $index) {
                unset($data['parents'][$index]);
            }
            $clinical = array_filter(Arr::except($data['answers'], ['respondido_por', 'data_preenchimento', '_importacao']), fn ($v) => $v !== null && $v !== '' && $v !== []);
            if ($clinical && $pending) {
                throw ValidationException::withMessages(['anamnese_pendente' => 'Há respostas na anamnese. Revise-as antes de concluir.']);
            }
            $data['anamnese_pendente'] = ! $clinical && $pending;
            app(ValidadorFicha::class)->validar($data);
            $adopted = Arr::only($data, ['child', 'guardian', 'parents', 'housing', 'family', 'contacts', 'answers']);
            $report = ['arquivo' => $review['arquivo'], 'sha256' => hash_file('sha256', Storage::disk('local')->path(self::DIRECTORY.'/'.$token.'.xlsx')),
                'originais' => $data['originals'], 'decisoes' => $history, 'adotados' => $adopted,
                'avisos' => $data['warnings'], 'anamnese_pendente' => $data['anamnese_pendente'],
                'usuario_id' => $admin->id, 'data' => now()->toIso8601String()];
            $file = new UploadedFile(Storage::disk('local')->path(self::DIRECTORY.'/'.$token.'.xlsx'), $review['arquivo'], null, null, true);
            $result = app(ImportadorCrianca::class)->importar($file, AnoLetivo::findOrFail($review['ano_letivo_id']), $review['periodo'], $admin, $data, $report, $token.'.xlsx');
            $review['confirmada_id'] = $result['crianca']->id;
            $this->salvar($token, $review);
            Storage::disk('local')->delete(self::DIRECTORY.'/'.$token.'.xlsx');
            return $result;
        });
    }

    public function cancelar(string $token, User $admin): void
    {
        $this->exclusivo($token, $admin, function ($review) use ($token) {
            abort_if(isset($review['confirmada_id']) || Crianca::where('anexo_excel_matricula', 'importacoes/criancas/'.$token.'.xlsx')->exists(), 409);
            $review['cancelada'] = true;
            $this->salvar($token, $review);
            Storage::disk('local')->delete(self::DIRECTORY.'/'.$token.'.xlsx');
        });
    }

    private function validarValor(mixed $value, array $issue, int $id): mixed
    {
        try {
            $value = match ($issue['tipo']) {
                'date' => NormalizadorFicha::data($value),
                'cpf' => NormalizadorFicha::documento((string) $value, 11),
                'integer', 'age' => NormalizadorFicha::inteiro($value, $issue['tipo'] === 'age' ? 999 : 2147483647),
                'money' => NormalizadorFicha::renda((string) $value)['duvida'] ? throw new \InvalidArgumentException('Informe valor monetário válido.') : NormalizadorFicha::renda((string) $value)['valor'],
                default => $value,
            };
            $rules = match ($issue['tipo']) {
                'boolean' => ['required', 'boolean'],
                'cpf' => ['required', 'digits:11'],
                'choice' => ['required', \Illuminate\Validation\Rule::in($issue['opcoes'])],
                'date' => ['required', 'date', 'before_or_equal:today'],
                'integer', 'age' => ['required', 'integer', 'min:0'],
                'money' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
                default => ['required', 'string', 'max:255'],
            };
            Validator::make(['valor' => $value], ['valor' => $rules])->validate();
            return $issue['tipo'] === 'boolean' ? (bool) $value : $value;
        } catch (\InvalidArgumentException|ValidationException $e) {
            throw ValidationException::withMessages(["decisoes.$id" => $issue['origem'].': valor inválido para '.$issue['campo'].'.']);
        }
    }

    private function exclusivo(string $token, User $admin, callable $callback): mixed
    {
        $this->consultar($token, $admin);
        $lock = $this->abrirLock($token);
        if (! $lock) {
            throw new \RuntimeException('Falha ao bloquear revisão.');
        }
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Revisão em uso.');
            }
            return $callback($this->consultar($token, $admin));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function salvar(string $token, array $review): void
    {
        $disk = Storage::disk('local');
        $path = self::DIRECTORY.'/'.$token.'.json';
        $temporary = $path.'.tmp';
        try {
            if (! $disk->put($temporary, Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))) || ! $disk->move($temporary, $path)) {
                throw new \RuntimeException('Falha ao guardar revisão.');
            }
        } finally {
            $disk->delete($temporary);
        }
    }

    private function abrirLock(string $token)
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORY.'/locks');
        // Reusable lock stripes bound storage to 256 files and avoid unlink races.
        return fopen($disk->path(self::DIRECTORY.'/locks/'.substr($token, 0, 2).'.lock'), 'c');
    }

    private function autorizar(User $admin): void
    {
        abort_unless($admin->ativo && $admin->isAdmin(), 403);
    }

    public function limparExpiradas(): int
    {
        $disk = Storage::disk('local');
        $count = 0;
        foreach ($disk->files(self::DIRECTORY) as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }
            $lock = $this->abrirLock(basename($file, '.json'));
            if (! $lock) continue;
            try {
                if (! flock($lock, LOCK_EX | LOCK_NB)) continue;
                $review = json_decode(Crypt::decryptString($disk->get($file)), true, 512, JSON_THROW_ON_ERROR);
                if ($review['expira_em'] <= now()->timestamp) {
                    $disk->delete([$file, substr($file, 0, -5).'.xlsx']);
                    $count++;
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            // Do not unlink lock files: another process may already be waiting on their inode.
        }
        // Recover uploads interrupted before their review was persisted, and interrupted atomic writes.
        foreach ($disk->files(self::DIRECTORY) as $file) {
            if (! preg_match('/^([a-f0-9]{64})\.(xlsx|json\.tmp)$/D', basename($file), $match)
                || $disk->lastModified($file) > now()->subHours(24)->timestamp) {
                continue;
            }
            $lock = $this->abrirLock($match[1]);
            if (! $lock) continue;
            try {
                if (! flock($lock, LOCK_EX | LOCK_NB)) continue;
                if ($match[2] === 'json.tmp' || ! $disk->exists(self::DIRECTORY.'/'.$match[1].'.json')) {
                    $disk->delete($file);
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
        return $count;
    }
}
