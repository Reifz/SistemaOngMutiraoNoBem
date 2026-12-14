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
        if (! $data['guardian']['cpf'] && ! $data['guardian']['data_nascimento']) {
            $messages[] = '1.Matrícula!L42/O40: informe CPF ou nascimento para identificar o responsável principal.';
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

    public function verificarDuplicidade(array $child): void
    {
        // Normalize existing records too: legacy documents contain punctuation.
        foreach (Crianca::select('id', 'nome', 'cpf', 'data_nascimento')->cursor() as $existing) {
            $sameCpf = $child['cpf'] && NormalizadorFicha::documento($existing->cpf, 11) === $child['cpf'];
            $sameIdentity = NormalizadorFicha::nome($existing->nome) === NormalizadorFicha::nome($child['nome'])
                && $existing->data_nascimento->format('Y-m-d') === $child['data_nascimento'];
            if ($sameCpf && ! $sameIdentity) {
                throw ValidationException::withMessages(['arquivo' => "1.Matrícula!B9: revise o CPF da criança {$child['nome']}, pois esse mesmo CPF já aparece no cadastro da criança #{$existing->id} — {$existing->nome}. Confira o documento nas duas fichas e corrija a informação incorreta antes de importar novamente."]);
            }
            if ($sameIdentity) {
                throw ValidationException::withMessages(['arquivo' => "1.Matrícula!B4/F5/B9: criança já cadastrada: #{$existing->id} — {$existing->nome}. Consulte o histórico desse cadastro."]);
            }
        }
    }
}
