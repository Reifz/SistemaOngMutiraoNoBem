<?php

namespace App\Services\Importacao;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Recovery is confined to Excel imports; manual form validation is unchanged. */
class RecuperadorFicha
{
    public function recuperar(array $data): array
    {
        $history = [];
        $today = now('America/Sao_Paulo')->toDateString();
        $record = function (string $field, mixed $value, string $reason, ?array $issue = null) use (&$data, &$history) {
            $source = $data['originals'][$field] ?? [];
            $decision = $issue ?? [
                'campo' => $field, 'origem' => $source['origem'] ?? '1.Matrícula: '.$field,
                'original' => $source['original'] ?? Arr::get($data, $field), 'motivo' => $reason,
            ];
            $decision['motivo'] = $reason;
            $history[] = $decision + ['acao' => 'automatico', 'adotado' => $value, 'data' => now()->toIso8601String()];
            Arr::set($data, $field, $value);
            $data['warnings'][] = $decision['origem'].': '.$field.' — '.$reason.' Valor adotado: '.(is_bool($value) ? ($value ? 'Sim' : 'Não') : ($value ?? 'nulo')).'.';
        };

        if (trim((string) $data['child']['nome']) === '') {
            throw ValidationException::withMessages(['arquivo' => '1.Matrícula!B4: nome da criança obrigatório.']);
        }
        $omitted = [];
        foreach ($data['issues'] as $issue) {
            $field = $issue['campo'];
            if (in_array(implode('.', array_slice(explode('.', $field), 0, 2)), $omitted)) {
                continue;
            }
            // Missing mandatory values receive their defaults below, once the name is bounded.
            if (in_array($field, ['child.data_nascimento', 'guardian.nome'])) {
                continue;
            }
            $value = $issue['tipo'] === 'omission' ? null : $issue['sugestao'];
            $record($field, $value, $issue['motivo'], $issue);
            if ($issue['tipo'] === 'omission') {
                $prefix = implode('.', array_slice(explode('.', $field), 0, 2));
                $omitted[] = $prefix;
                Arr::forget($data, $prefix);
            }
        }

        // Bound every column that is persisted, including narrower annual enrollment columns.
        $limits = [
            'child' => ['sexo' => 20, 'cor_raca' => 50, 'cpf' => 20, 'rg' => 20, 'tipo_escola' => 50, 'serie' => 100, 'periodo_escolar' => 50],
            'guardian' => ['parentesco' => 50, 'estado_civil' => 50, 'cpf' => 20, 'rg' => 20],
            'parents' => ['parentesco' => 50, 'estado_civil' => 50, 'cpf' => 20, 'rg' => 20],
            'housing' => ['cep' => 20], 'family' => [], 'contacts' => [],
        ];
        foreach ($limits as $group => $columns) {
            $rows = in_array($group, ['parents', 'family', 'contacts']) ? $data[$group] : ['' => $data[$group]];
            foreach ($rows as $index => $row) {
                foreach ($row as $key => $value) {
                    $field = $group.($index === '' ? '' : '.'.$index).'.'.$key;
                    $limit = $columns[$key] ?? 255;
                    if ($group === 'family' && $key === 'fatores_risco' && is_string($value) && strlen($value) > 65535) {
                        $record($field, null, 'Texto excede o limite de armazenamento de 65535 bytes.');
                    }
                    if (is_string($value) && ! ($group === 'family' && $key === 'fatores_risco') && mb_strlen($value) > $limit) {
                        $adopted = $field === 'child.nome' ? mb_substr($value, 0, $limit) : null;
                        // Related names are NOT NULL in the existing schema; omit such rows.
                        $record($field, $adopted, "Valor excede o limite de {$limit} caracteres.");
                        if ($key === 'nome' && in_array($group, ['parents', 'family'])) {
                            unset($data[$group][$index]);
                            break;
                        }
                    }
                    if (str_starts_with($key, 'data_') && $value !== null) {
                        try {
                            $date = NormalizadorFicha::data($value);
                            if ($date > $today || $date < '1000-01-01') {
                                throw new \InvalidArgumentException('Data futura ou fora do intervalo permitido.');
                            }
                        } catch (\InvalidArgumentException $e) {
                            $record($field, null, $e->getMessage());
                        }
                    }
                    if ($key === 'cpf' && $value !== null && ! preg_match('/^\d{11}$/D', $value)) {
                        $record($field, null, 'CPF deve conter 11 dígitos.');
                    }
                    if ($key === 'cep' && $value !== null && ! preg_match('/^\d{8}$/D', $value)) {
                        $record($field, null, 'CEP deve conter 8 dígitos.');
                    }
                    if ($key === 'renda' && $value !== null && (! is_numeric($value) || $value < 0 || $value > 99999999.99)) {
                        $record($field, null, 'Renda fora do intervalo permitido.');
                    }
                }
            }
        }
        $provisional = empty($data['child']['data_nascimento']);
        if ($provisional) {
            $issue = collect($data['issues'])->firstWhere('campo', 'child.data_nascimento');
            $record('child.data_nascimento', $today, 'Nascimento ausente ou inválido: data atual de São Paulo adotada como valor provisório.', $issue);
        }
        if (empty($data['guardian']['nome'])) {
            $record('guardian.nome', mb_substr('NAO_INFORMADO_CRIANCA_'.$data['child']['nome'], 0, 255), 'Nome do responsável ausente ou inválido: nome provisório gerado.');
        }
        $data['contacts'] = array_values(array_filter($data['contacts'], fn ($contact) => ! empty($contact['numero'])));
        $data['guardian']['telefone'] = $data['contacts'][0]['numero'] ?? null;
        $data['guardian']['telefone_secundario'] = $data['contacts'][1]['numero'] ?? null;
        if (! empty($data['answers']['data_preenchimento']) && $data['answers']['data_preenchimento'] > $today) {
            $record('answers.data_preenchimento', null, 'Data futura.');
        }
        $data['metadata']['data_ficha'] = $data['answers']['data_preenchimento'] ?? null;
        $data['nascimento_provisorio'] = $provisional;
        $clinical = array_filter(Arr::except($data['answers'], ['respondido_por', 'data_preenchimento', '_importacao']), fn ($value) => $value !== null && $value !== '' && $value !== []);
        $data['anamnese_pendente'] = ! $clinical;

        return ['data' => $data, 'decisoes' => $history];
    }
}
