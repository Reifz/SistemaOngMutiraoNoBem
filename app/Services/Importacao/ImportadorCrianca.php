<?php

namespace App\Services\Importacao;

use App\Models\Anamnese;
use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\Inscricao;
use App\Models\LogAuditoria;
use App\Models\Matricula;
use App\Models\Responsavel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportadorCrianca
{
    public function __construct(private LeitorFichaExcel $reader, private MapeadorFicha $mapper, private ValidadorFicha $validator) {}

    public function importar(UploadedFile $file, AnoLetivo $year, string $period, User $admin): array
    {
        abort_unless($admin->ativo && $admin->isAdmin(), 403);
        $start = hrtime(true);
        $book = $this->reader->ler($file->getRealPath());
        try {
            $data = $this->mapper->mapear($book);
        } finally {
            $book->disconnectWorksheets();
        }
        $this->validator->validar($data);
        $path = null;
        try {
            $child = DB::transaction(function () use ($data, $file, $year, $period, $admin, &$path, $start) {
                // A common lock serializes imports across school years before checking identity.
                AnoLetivo::orderBy('id')->lockForUpdate()->firstOrFail();
                $this->validator->verificarDuplicidade($data['child']);
                $guardian = $this->responsavel($data['guardian']);
                $path = $file->store('importacoes/criancas', 'local');
                if (! $path) {
                    throw new \RuntimeException('Falha ao guardar o arquivo original.');
                }
                $child = Crianca::create($data['child'] + [
                    'responsavel_id' => $guardian->id,
                    'anexo_excel_matricula' => $path,
                    'status' => 'ANAMNESE_CONCLUIDA',
                    'periodo_ong' => $period,
                ]);
                $child->responsaveis()->attach($guardian->id, ['parentesco' => $data['guardian']['parentesco'], 'principal' => true]);
                foreach ($data['parents'] as $parentData) {
                    $parent = $this->responsavel($parentData);
                    if (! $child->responsaveis()->where('responsaveis.id', $parent->id)->exists()) {
                        $child->responsaveis()->attach($parent->id, ['parentesco' => $parentData['parentesco'], 'principal' => false]);
                    }
                }
                // Existing guardians are reused without changing their contacts or other data.
                if ($guardian->wasRecentlyCreated) {
                    foreach ($data['contacts'] as $contact) {
                        $guardian->contatos()->create($contact);
                    }
                }
                $child->moradia()->create($data['housing']);
                foreach ($data['family'] as $member) {
                    $child->familiares()->create($member);
                }
                Inscricao::create(['crianca_id' => $child->id, 'status' => 'APROVADA', 'consentimento_lgpd' => null, 'data_criacao' => now()]);
                $annual = array_intersect_key($data['child'], array_flip(['escola', 'tipo_escola', 'serie', 'periodo_escolar', 'data_matricula', 'data_desligamento', 'motivo_desligamento']));
                Matricula::create($annual + ['crianca_id' => $child->id, 'ano_letivo_id' => $year->id, 'periodo_ong' => $period, 'status' => 'ANAMNESE_CONCLUIDA', 'origem' => 'IMPORTACAO_EXCEL']);
                Anamnese::create(['crianca_id' => $child->id, 'ano_letivo_id' => $year->id, 'dados_json' => $data['answers'] + ['_importacao' => $data['metadata']]]);
                LogAuditoria::create([
                    'usuario_id' => $admin->id, 'acao' => 'Importação Excel: matrícula e anamnese concluídas',
                    'tabela_afetada' => 'criancas', 'registro_id' => $child->id, 'data_hora' => now(),
                    'detalhes' => json_encode(['arquivo' => $file->getClientOriginalName(), 'ano' => $year->ano, 'periodo' => $period, 'avisos' => $data['warnings'], 'ficha' => $data['metadata'], 'tempo_ms' => round((hrtime(true) - $start) / 1e6, 2), 'pico_memoria_bytes' => memory_get_peak_usage(true)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);

                return $child;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return ['crianca' => $child, 'avisos' => $data['warnings']];
    }

    private function responsavel(array $data): Responsavel
    {
        $cpf = $data['cpf'] ?? null;
        $birth = $data['data_nascimento'] ?? null;
        $matches = [];
        foreach (Responsavel::cursor() as $existing) {
            if ($cpf) {
                $match = NormalizadorFicha::documento($existing->cpf, 11) === $cpf;
            } else {
                $match = $birth && $existing->data_nascimento?->format('Y-m-d') === $birth
                    && NormalizadorFicha::nome($existing->nome) === NormalizadorFicha::nome($data['nome']);
            }
            if ($match) {
                $matches[] = $existing;
            }
        }
        if (count($matches) > 1) {
            throw ValidationException::withMessages(['arquivo' => '1.Matrícula!B39/L42: mais de um responsável coincide com a identificação. Revise os cadastros existentes.']);
        }

        return $matches[0] ?? Responsavel::create($data + ['email' => null, 'telefone' => null, 'consentimento_lgpd' => null]);
    }
}
