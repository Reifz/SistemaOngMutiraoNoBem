<?php

namespace App\Services;

use App\Models\Crianca;
use App\Models\LogAuditoria;
use App\Models\Mensagem;
use App\Models\Responsavel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CriancaDeletionService
{
    private const ANEXOS = [
        'anexo_certidao', 'anexo_excel_matricula', 'anexo_rg', 'anexo_cpf',
        'anexo_comprovante_residencia', 'anexo_comprovante_escolaridade', 'anexo_comprovante_renda',
    ];

    /** Returns false when the database deletion succeeded but attachment cleanup needs attention. */
    public function delete(Crianca $crianca, User $actor): bool
    {
        $paths = DB::transaction(function () use ($crianca, $actor) {
            $child = Crianca::whereKey($crianca->id)->lockForUpdate()->firstOrFail();
            $paths = array_filter($child->only(self::ANEXOS));
            $guardianIds = $child->responsaveis()->pluck('responsaveis.id')->push($child->responsavel_id)->unique();
            $guardians = Responsavel::whereIn('id', $guardianIds)->orderBy('id')->lockForUpdate()->get();

            Mensagem::where('crianca_id', $child->id)->delete();
            // The foreign keys cascade to all annual records, family, housing and guardian links.
            $child->delete();

            foreach ($guardians as $guardian) {
                if (! $guardian->criancasDiretas()->exists() && ! $guardian->criancas()->exists()) {
                    if ($guardian->anexo_rg) {
                        $paths[] = $guardian->anexo_rg;
                    }
                    $guardian->delete();
                }
            }

            LogAuditoria::create([
                'usuario_id' => $actor->id,
                'acao' => 'Cadastro: Excluiu criança definitivamente',
                'tabela_afetada' => 'criancas',
                'registro_id' => $child->id,
                'detalhes' => 'Cadastro e dados vinculados excluídos. Responsáveis compartilhados preservados.',
                'data_hora' => now(),
            ]);

            return array_unique($paths);
        });

        // Files are removed only after commit, so a database failure preserves all attachments.
        $complete = true;
        foreach ($paths as $path) {
            try {
                if ($this->isReferenced($path)) {
                    continue;
                }
                if ((! str_starts_with($path, 'anexos/') && ! str_starts_with($path, 'importacoes/criancas/')) || preg_match('~(?:^|/)\.\.(?:/|$)|\\\\~', $path)) {
                    throw new RuntimeException('Caminho de anexo inválido para exclusão.');
                }
                foreach (['local', 'public'] as $disk) {
                    $storage = Storage::disk($disk);
                    if ($storage->exists($path) && ! $storage->delete($path)) {
                        throw new RuntimeException('Não foi possível remover o anexo.');
                    }
                }
            } catch (Throwable $exception) {
                $complete = false;
                Log::error('Falha na remoção de anexo após exclusão de criança.', [
                    'crianca_id' => $crianca->id, 'path' => $path, 'exception' => $exception,
                ]);
            }
        }

        return $complete;
    }

    private function isReferenced(string $path): bool
    {
        return Crianca::where(function ($query) use ($path) {
            foreach (self::ANEXOS as $field) {
                $query->orWhere($field, $path);
            }
        })->exists() || Responsavel::where('anexo_rg', $path)->exists();
    }
}
