<?php

namespace App\Services\Importacao;

use Illuminate\Support\Str;

class CamposRevisao
{
    public static function rotulo(string $path): string
    {
        $parts = explode('.', $path);
        $group = array_shift($parts);
        $label = match ($group) {
            'child' => 'Criança', 'guardian' => 'Responsável principal', 'housing' => 'Moradia',
            'family' => 'Familiar', 'parents' => 'Responsável', 'contacts' => 'Contato', 'answers' => 'Anamnese',
            default => $group,
        };
        if (isset($parts[0]) && ctype_digit($parts[0])) {
            $label .= ' '.((int) array_shift($parts) + 1);
        }
        $field = implode('_', $parts);
        $field = [
            'data_nascimento' => 'Data de nascimento', 'data_inscricao' => 'Data de inscrição',
            'data_matricula' => 'Data de matrícula', 'data_preenchimento' => 'Data da anamnese',
            'grau_instrucao' => 'Escolaridade', 'situacao_pais' => 'Situação dos pais',
            'responsavel_rotina' => 'Responsáveis pela rotina', 'esta_na_escola' => 'Está na escola?',
            'numero_comodos' => 'Número de cômodos', 'numero_moradores' => 'Número de moradores',
            'cpf' => 'CPF', 'rg' => 'RG', 'cep' => 'CEP',
        ][$field] ?? Str::headline($field);
        return $label.' — '.$field;
    }
}
