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

class ImportadorCrianca
{
    public function __construct(private ValidadorFicha $validator) {}

    public function importar(UploadedFile $file, AnoLetivo $year, string $period, User $admin, array $data, array $report, string $destination): array
    {
        abort_unless($admin->ativo && $admin->isAdmin(), 403);
        $start = hrtime(true);
        $this->validator->validar($data);
        $path = null;
        try {
            $child = DB::transaction(function () use ($data, $report, $destination, $file, $year, $period, $admin, &$path, $start) {
                // A common lock serializes imports across school years before checking identity.
                AnoLetivo::orderBy('id')->lockForUpdate()->firstOrFail();
                $conflicts = $this->validator->verificarDuplicidade($data['child'], ! empty($data['nascimento_provisorio']));
                $report['conflitos_documentos'] = $conflicts;
                foreach ($conflicts as $field => $conflict) {
                    $data['child'][$field] = null;
                    $report['adotados']['child'][$field] = null;
                    $matches = implode(', ', array_map(fn ($record) => '#'.$record['id'].' — '.$record['nome'], $conflict['cadastros']));
                    $data['warnings'][] = strtoupper($field)." da criança não foi preenchido na importação porque coincide com {$matches}. O original foi preservado no relatório para conferência e correção manual.";
                }
                $guardian = $this->responsavel($data['guardian'], $data['warnings']);
                $report['adotados']['guardian'] = $this->dadosResponsavel($guardian, $data['guardian']);
                if (! $guardian->wasRecentlyCreated) {
                    $report['adotados']['contacts'] = $guardian->contatos->map(fn ($contact) => $contact->only(['tipo', 'numero', 'pessoa_contato']))->all();
                }
                $path = $file->storeAs('importacoes/criancas', $destination, 'local');
                if (! $path) {
                    throw new \RuntimeException('Falha ao guardar o arquivo original.');
                }
                $child = Crianca::create($data['child'] + [
                    'responsavel_id' => $guardian->id,
                    'anexo_excel_matricula' => $path,
                    'status' => empty($data['anamnese_pendente']) ? 'ANAMNESE_CONCLUIDA' : 'APROVADA',
                    'dados_importacao' => $report,
                    'periodo_ong' => $period,
                ]);
                $child->responsaveis()->attach($guardian->id, ['parentesco' => $data['guardian']['parentesco'], 'principal' => true]);
                foreach ($data['parents'] as $index => $parentData) {
                    $parent = $this->responsavel($parentData, $data['warnings']);
                    $report['adotados']['parents'][$index] = $this->dadosResponsavel($parent, $parentData);
                    if (! $child->responsaveis()->where('responsaveis.id', $parent->id)->exists()) {
                        $child->responsaveis()->attach($parent->id, ['parentesco' => $parentData['parentesco'], 'principal' => false]);
                    }
                }
                $report['avisos'] = $data['warnings'];
                $child->update(['dados_importacao' => $report]);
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
                Matricula::create($annual + ['crianca_id' => $child->id, 'ano_letivo_id' => $year->id, 'periodo_ong' => $period, 'status' => empty($data['anamnese_pendente']) ? 'ANAMNESE_CONCLUIDA' : 'APROVADA', 'origem' => 'IMPORTACAO_EXCEL']);
                if (empty($data['anamnese_pendente'])) {
                    Anamnese::create(['crianca_id' => $child->id, 'ano_letivo_id' => $year->id, 'dados_json' => $data['answers'] + ['_importacao' => $data['metadata']]]);
                }
                LogAuditoria::create([
                    'usuario_id' => $admin->id, 'acao' => empty($data['anamnese_pendente']) ? 'Importação Excel: matrícula e anamnese concluídas' : 'Importação Excel: anamnese pendente',
                    'tabela_afetada' => 'criancas', 'registro_id' => $child->id, 'data_hora' => now(),
                    'detalhes' => json_encode(['ano' => $year->ano, 'periodo' => $period, 'quantidade_avisos' => count($data['warnings']), 'decisoes' => count($report['decisoes']), 'anamnese_pendente' => ! empty($data['anamnese_pendente']), 'tempo_ms' => round((hrtime(true) - $start) / 1e6, 2)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);

                return $child;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return ['crianca' => $child, 'avisos' => $child->dados_importacao['avisos']];
    }

    private function responsavel(array $data, array &$warnings): Responsavel
    {
        $cpf = $data['cpf'] ?? null;
        $birth = $data['data_nascimento'] ?? null;
        $matches = [];
        if (str_starts_with($data['nome'], 'NAO_INFORMADO_CRIANCA_')) {
            return Responsavel::create($data + ['email' => null, 'telefone' => null, 'consentimento_lgpd' => null]);
        }
        foreach (Responsavel::cursor() as $existing) {
            if (str_starts_with($existing->nome, 'NAO_INFORMADO_CRIANCA_')) {
                continue;
            }
            if ($cpf) {
                $match = NormalizadorFicha::documento($existing->cpf) === $cpf;
            } else {
                $match = $birth && $existing->data_nascimento?->format('Y-m-d') === $birth
                    && NormalizadorFicha::nome($existing->nome) === NormalizadorFicha::nome($data['nome']);
            }
            if ($match) {
                $matches[] = $existing;
            }
        }
        if (count($matches) > 1) {
            $warnings[] = '1.Matrícula!B39/L42: mais de um responsável coincide com a identificação. Criado cadastro separado para conferência; cadastros existentes preservados.';
            $matches = [];
        }

        return $matches[0] ?? Responsavel::create($data + ['email' => null, 'telefone' => null, 'consentimento_lgpd' => null]);
    }

    private function dadosResponsavel(Responsavel $guardian, array $source): array
    {
        $values = [];
        foreach ($source as $key => $value) {
            $adopted = $key === 'parentesco' ? $value : $guardian->getAttribute($key);
            $values[$key] = $adopted instanceof \DateTimeInterface ? $adopted->format('Y-m-d') : $adopted;
        }
        return $values;
    }
}
