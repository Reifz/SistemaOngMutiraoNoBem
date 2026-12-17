<?php

namespace App\Services\Importacao;

use App\Models\Crianca;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidadorFicha
{
    public function validar(array $data): void
    {
        $rules = [
            'child.nome' => 'required|string|max:255',
            'child.data_nascimento' => 'required|date|before_or_equal:today',
            'child.cpf' => 'nullable|digits:11',
            'guardian.nome' => 'required|string|max:255',
            'guardian.cpf' => 'nullable|digits:11',
            'guardian.data_nascimento' => 'nullable|date|before_or_equal:today',
            'answers' => 'present|array',
            'family.*.renda' => 'nullable|numeric|min:0|max:99999999.99',
            'family.*.data_nascimento' => 'nullable|date|before_or_equal:today',
            'parents.*.data_nascimento' => 'nullable|date|before_or_equal:today',
        ];
        $validator = Validator::make($data, $rules);
        $messages = [];
        $origins = [
            'child.nome' => '1.Matrícula!B4', 'child.data_nascimento' => '1.Matrícula!F5',
            'child.cpf' => '1.Matrícula!B9', 'guardian.nome' => '1.Matrícula!B39',
            'guardian.cpf' => '1.Matrícula!L42', 'guardian.data_nascimento' => '1.Matrícula!O40',
            'answers' => '2.Anamnese!C20:BH126',
        ];
        foreach ($validator->errors()->messages() as $key => $errors) {
            foreach ($errors as $error) {
                $messages[] = ($origins[$key] ?? '1.Matrícula: '.$key).': '.$error;
            }
        }
        // Validate lengths before inserting, consistently across SQLite and MySQL.
        foreach (['child', 'guardian', 'housing'] as $group) {
            foreach ($data[$group] as $key => $value) {
                if (is_string($value) && mb_strlen($value) > 255) {
                    $messages[] = "1.Matrícula: {$group}.{$key} excede 255 caracteres.";
                }
            }
        }
        $clinical = array_filter(array_diff_key($data['answers'], array_flip(['respondido_por', 'data_preenchimento', '_importacao'])), fn ($v) => $v !== null && $v !== '' && $v !== []);
        if (! $clinical && empty($data['anamnese_pendente'])) {
            $messages[] = '2.Anamnese!C20:BH126: informe pelo menos uma resposta reconhecível.';
        }
        if ($messages) {
            throw ValidationException::withMessages(['arquivo' => $messages]);
        }
    }

    public function verificarDuplicidade(array $child, bool $provisional = false): array
    {
        $conflicts = [];
        // Normalize existing records too: legacy documents contain punctuation.
        foreach (Crianca::select('id', 'nome', 'cpf', 'rg', 'data_nascimento', 'dados_importacao')->cursor() as $existing) {
            $existingBirth = $existing->data_nascimento->format('Y-m-d');
            $existingProvisional = ($existing->dados_importacao['nascimento_provisorio'] ?? null) === $existingBirth;
            $sameIdentity = NormalizadorFicha::nome($existing->nome) === NormalizadorFicha::nome($child['nome'])
                && ($provisional || $existingProvisional || $existingBirth === $child['data_nascimento']);
            if ($sameIdentity) {
                throw ValidationException::withMessages(['arquivo' => "1.Matrícula!B4/F5/B9: criança já cadastrada: #{$existing->id} — {$existing->nome}. Consulte o histórico desse cadastro."]);
            }
            foreach (['cpf', 'rg'] as $field) {
                $value = $this->documentoComparavel($child[$field] ?? null, $field);
                if ($value !== '' && $value === $this->documentoComparavel($existing->$field, $field)) {
                    $conflicts[$field]['original'] = $child[$field];
                    $conflicts[$field]['cadastros'][] = ['id' => $existing->id, 'nome' => $existing->nome];
                }
            }
        }
        return $conflicts;
    }

    private function documentoComparavel(?string $value, string $field): string
    {
        return $field === 'cpf'
            ? (NormalizadorFicha::documento($value, 11) ?? '')
            : preg_replace('/[^A-Z0-9]/', '', strtoupper($value ?? ''));
    }
}
