<?php

namespace App\Services\Importacao;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class MapeadorFicha
{
    public const ABA_MATRICULA = '1.Matrícula';

    public const ABA_ANAMNESE = '2.Anamnese';

    // Each range starts at the label and ends before the next field.
    public const CRIANCA = [
        'nome' => 'B4:O4', 'data_nascimento' => 'F5:V5', 'cor_raca' => 'B5:E5',
        'data_inscricao' => 'B6:E6', 'data_matricula' => 'F6:I6', 'data_desligamento' => 'J6:M6',
        'escola' => 'F7:R7', 'serie' => 'B8:F8', 'certidao_nascimento' => 'K8:R8',
        'certidao_folha' => 'S8:T8', 'certidao_livro' => 'U8:V8',
        'cpf' => 'B9:F9', 'rg' => 'G9:J9', 'naturalidade' => 'O9:V9',
    ];

    public const RESPONSAVEL = [
        'nome' => 'B39:N39', 'parentesco' => 'O39:V39', 'data_nascimento' => 'O40:T40',
        'cpf' => 'L42:N42', 'rg' => 'O42:V42',
    ];

    public const MORADIA = [
        'endereco' => 'B13:N13', 'complemento' => 'O13:V13', 'cep' => 'B14:F14',
        'bairro' => 'G14:K14', 'ponto_referencia' => 'L14:V14',
        'numero_comodos' => 'L15:N15', 'numero_moradores' => 'O15:V15',
    ];

    // key => [question cell, response range, options or null (free text)]
    public const ANAMNESE = [
        'apelidos' => ['C20', 'L20:BH21', null],
        'apelidos_indesejados' => ['C22', 'X22:BH26', null],
        'responsavel_rotina' => ['C30', 'AB30:BH30', ['mae' => 'Mãe', 'pai' => 'Pai', 'mae e pai' => 'Mãe e Pai', 'outros' => 'Outros']],
        'motivo_responsavel_rotina' => ['C32', 'C33:BH33', null],
        'parentes_proximos' => ['C34', 'S34:BH34', ['sim' => 'Sim', 'nao' => 'Não']],
        'situacao_pais' => ['C36', 'K36:BH36', ['casados' => 'Casados', 'união estável' => 'União Estável', 'separados' => 'Separados', 'outro' => 'Outro']],
        'dinamica_guarda_convivencia' => ['C38', 'C39:BH43', null],
        'idade_entrada_escola' => ['C47', 'Q47:BH47', null],
        'frequentou_educacao_infantil' => ['C49', 'P49:BH49', ['sim' => 'Sim', 'nao' => 'Não']],
        'reprovado' => ['C51', 'P51:BH51', ['sim' => 'Sim', 'nao' => 'Não']],
        'reforco' => ['C53', 'P53:BH53', ['sim' => 'Sim', 'nao' => 'Não']],
        'dificuldade_aprendizagem' => ['C55', 'X55:BH56', null],
        'problema_professores' => ['C57', 'V57:BH58', null],
        'comportamento_escola' => ['C59', 'O59:BH60', null],
        'queixas_problemas_escola' => ['C61', 'AK61:BH61', null],
        'desejada' => ['C68', 'L68:BH68', ['sim' => 'Sim', 'nao' => 'Não']],
        'causou_transtorno_pais' => ['C70', 'Z70:BH71', null],
        'problemas_desenvolvimento' => ['C74', 'AM74:BH77', null],
        'tratamento_especializado' => ['C87', 'AO87:BH89', null],
        'problemas_saude_especificos' => ['C93', 'AF93:BH96', null],
        'fator_marcante' => ['C100', 'AW100:BH100', null],
        'relacao_familiares' => ['C105', 'W105:BH105', null],
        'atitude_pais_limites' => ['C109', 'AH109:BH110', null],
        'reacao_crianca_limites' => ['C111', 'L111:BH112', null],
        'protege_crianca' => ['C113', 'M113:BH114', null],
        'auxilia_estudos' => ['C115', 'V115:BH116', null],
        'responsabilidades_casa' => ['C117', 'Z117:BH118', null],
        'relacao_colegas' => ['C119', 'S119:BH119', null],
        'gosta_na_crianca' => ['C122', 'R122:BH123', null],
        'desagrada_na_crianca' => ['C124', 'W124:BH126', null],
    ];

    public function mapear(Spreadsheet $book): array
    {
        foreach ([self::ABA_MATRICULA, self::ABA_ANAMNESE, '3.Acompanhamento'] as $title) {
            if (! $book->getSheetByName($title)) {
                throw ValidationException::withMessages(['arquivo' => "Modelo incompatível: aba {$title} ausente."]);
            }
        }
        $m = new CelulasFicha($book->getSheetByName(self::ABA_MATRICULA));
        $a = new CelulasFicha($book->getSheetByName(self::ABA_ANAMNESE));
        foreach ([[$m, 'B4', 'Nome da Cça/Adol'], [$m, 'F5', 'Data de Nascimento'], [$m, 'B39', 'Nome do Responsável'], [$m, 'C22', 'Nome'], [$a, 'B2', 'Anamnese'], [$a, 'B85', 'HISTÓRICO CLÍNICO'], [$a, 'C47', 'Entrou com que idade']] as [$sheet, $cell, $label]) {
            if (! str_contains(NormalizadorFicha::nome((string) $sheet->valor($cell)), NormalizadorFicha::nome($label))) {
                throw ValidationException::withMessages(['arquivo' => $sheet->origem($cell).": rótulo esperado não encontrado ({$label})."]);
            }
        }
        $warnings = [];
        $map = function (array $fields) use ($m, $book, &$warnings) {
            $result = [];
            foreach ($fields as $key => $range) {
                $value = $m->resposta($range);
                $origin = $m->origem($range);
                if (str_starts_with($key, 'data_')) {
                    try {
                        $value = NormalizadorFicha::data($value, $book->getExcelCalendar());
                    } catch (\InvalidArgumentException $e) {
                        throw ValidationException::withMessages(['arquivo' => $origin.': '.$e->getMessage()]);
                    }
                } elseif (in_array($key, ['cpf', 'cep'])) {
                    $value = NormalizadorFicha::documento($value, $key === 'cpf' ? 11 : 8);
                } elseif (str_starts_with($key, 'numero_')) {
                    if ($value !== null && ! ctype_digit($value)) {
                        throw ValidationException::withMessages(['arquivo' => $origin.': informe um número inteiro.']);
                    }
                }
                if ($value === null) {
                    $warnings[] = $origin.": {$key} não informado.";
                }
                $result[$key] = $value;
            }

            return $result;
        };
        $child = $map(self::CRIANCA);
        $child['sexo'] = $this->opcao($m, 'S4:V4', ['Feminino' => 'F', 'Masculino' => 'M']);
        $child['esta_na_escola'] = $this->booleano($m, 'B7:E7');
        $child['possui_deficiencia'] = $this->booleano($m, 'K9:N9');
        $child['tipo_escola'] = $this->opcao($m, 'S7:V7', ['Estadual' => 'Estadual', 'Municipal' => 'Municipal']);
        $child['periodo_escolar'] = $this->opcao($m, 'G8:J8', ['Manha' => 'Manhã', 'Tarde' => 'Tarde']);
        $child['motivo_desligamento'] = $this->opcao($m, 'N6:V6', ['Abandono' => 'Abandono', 'Óbito' => 'Óbito', 'Mudança de endereço' => 'Mudança de endereço', 'Limite de Idade' => 'Limite de Idade']);
        $child['idade'] = $this->idade($m->resposta('P4:R4'));
        $guardian = $map(self::RESPONSAVEL);
        $guardian['parentesco'] = $this->parentesco($guardian['parentesco']);
        $guardian['idade'] = $this->idade($m->resposta('U40:V40'));
        $guardian['estado_civil'] = $this->opcao($m, 'B40:N40', array_combine(['Solteiro', 'Casado', 'Separado', 'Divorciado', 'Viúvo', 'União Estável'], ['Solteiro', 'Casado', 'Separado', 'Divorciado', 'Viúvo', 'União Estável']));
        $education = $m->texto('B41:V41') ?? '';
        preg_match('/(Analfabeto|Ensino Fundamental|Ensino Médio|Ensino Superior)\s*:?\s*\(\s*x\s*\)\s*(Completo|Incompleto)?/iu', $education, $edu);
        $guardian['grau_instrucao'] = isset($edu[1]) ? trim($edu[1].' '.($edu[2] ?? '')) : null;
        $guardian['tem_cadastro_unico'] = $this->booleano($m, 'B42:K42');
        $guardian['recebe_bpc'] = $this->booleano($m, 'B44:V44');
        $guardian['recebe_transferencia_renda'] = $this->booleano($m, 'B43:V43');
        if ($guardian['recebe_transferencia_renda'] === null && $m->opcoes('B43:V43')) {
            $guardian['recebe_transferencia_renda'] = true;
        }
        $housing = $map(self::MORADIA);
        $housing['situacao_habitacional'] = $this->opcao($m, 'B15:K15', array_combine(['Cortiço', 'Comunidade', 'Loteamento', 'Outro'], ['Cortiço', 'Comunidade', 'Loteamento', 'Outro']));
        $housing['condicao_moradia'] = $this->opcao($m, 'B16:V16', array_combine(['Própria', 'Alugada', 'Cedida'], ['Própria', 'Alugada', 'Cedida']));
        $contacts = [];
        foreach (['Celular' => 'B18:F18', 'Residência' => 'G18:J18', 'Trabalho' => 'K18:N18', 'Outro 1' => 'O18:R18', 'Outro 2' => 'S18:V18', 'Recado' => 'B19:F19'] as $type => $range) {
            $text = $m->resposta($range);
            if (! $text) {
                $warnings[] = $m->origem($range).": contato {$type} não informado.";

                continue;
            }
            preg_match('/[+\d][\d\s().-]{6,}/u', $text, $phone);
            $number = NormalizadorFicha::documento($phone[0] ?? null);
            if (! $number || strlen($number) < 8 || strlen($number) > 15) {
                throw ValidationException::withMessages(['arquivo' => $m->origem($range).': telefone inválido.']);
            }
            $contacts[] = ['tipo' => $type, 'numero' => $number, 'pessoa_contato' => trim(str_replace($phone[0], '', $text)) ?: ($type === 'Recado' ? $m->resposta('G19:V19') : null)];
        }
        $guardian['email'] = null; // No email field exists in this template.
        $guardian['telefone'] = $contacts[0]['numero'] ?? null;
        $guardian['telefone_secundario'] = $contacts[1]['numero'] ?? null;
        $warnings[] = '1.Matrícula: o modelo não possui campo de e-mail; contato eletrônico não informado.';
        foreach ([
            [$child, ['sexo' => 'S4:V4', 'esta_na_escola' => 'B7:E7', 'possui_deficiencia' => 'K9:N9', 'tipo_escola' => 'S7:V7', 'periodo_escolar' => 'G8:J8']],
            [$guardian, ['estado_civil' => 'B40:N40', 'grau_instrucao' => 'B41:V41', 'tem_cadastro_unico' => 'B42:K42', 'recebe_transferencia_renda' => 'B43:V43', 'recebe_bpc' => 'B44:V44']],
            [$housing, ['situacao_habitacional' => 'B15:K15', 'condicao_moradia' => 'B16:V16']],
        ] as [$fields, $origins]) {
            foreach ($origins as $key => $range) {
                if ($fields[$key] === null) {
                    $warnings[] = $m->origem($range).": {$key} não informado ou sem marcação reconhecida.";
                }
            }
        }
        $family = [];
        for ($row = 23; $row <= 30; $row++) {
            $name = $m->texto("C{$row}:I{$row}");
            if (! $name) {
                continue;
            }
            try {
                $birth = NormalizadorFicha::data($m->valor('J'.$row), $book->getExcelCalendar());
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['arquivo' => $m->origem('J'.$row).': '.$e->getMessage()]);
            }
            $income = $m->valor('S'.$row);
            if ($income !== null && $income !== '') {
                $income = str_replace(['R$', ' '], '', (string) $income);
                if (str_contains($income, ',')) {
                    $income = str_replace(',', '.', str_replace('.', '', $income));
                }
                if (! is_numeric($income) || $income < 0) {
                    throw ValidationException::withMessages(['arquivo' => $m->origem('S'.$row).': renda inválida.']);
                }
            } else {
                $income = null;
            }
            $family[] = ['nome' => $name, 'data_nascimento' => $birth, 'grau_parentesco' => $m->valor('L'.$row), 'grau_instrucao' => $m->valor('M'.$row), 'estuda' => $this->simNaoTexto($m->valor('N'.$row)), 'inserido_cca' => $this->simNaoTexto($m->valor('O'.$row)), 'profissao' => $m->texto("P{$row}:R{$row}"), 'renda' => $income, 'fatores_risco' => $m->texto("U{$row}:V{$row}")];
            $family[array_key_last($family)]['idade'] = $this->idade($m->valor('K'.$row));
            foreach (['data_nascimento' => 'J', 'grau_parentesco' => 'L', 'grau_instrucao' => 'M', 'estuda' => 'N', 'inserido_cca' => 'O', 'profissao' => 'P', 'renda' => 'S', 'fatores_risco' => 'U'] as $key => $col) {
                if (end($family)[$key] === null || end($family)[$key] === '') {
                    $warnings[] = $m->origem($col.$row).": {$key} do familiar não informado.";
                }
            }
        }
        $parents = [];
        foreach ([['B10:L10', 'G11:J11', 'B12:I12', 'J12:L12', 'MAE'], ['M10:V10', 'O11:V11', 'M12:R12', 'S12:V12', 'PAI']] as [$nameRange, $birthRange, $jobRange, $unemployedRange, $kinship]) {
            if (! $name = $m->resposta($nameRange)) {
                continue;
            }
            try {
                $birth = NormalizadorFicha::data($m->resposta($birthRange), $book->getExcelCalendar());
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['arquivo' => $m->origem($birthRange).': '.$e->getMessage()]);
            }
            $parent = ['nome' => $name, 'data_nascimento' => $birth, 'parentesco' => $kinship, 'profissao' => $m->resposta($jobRange), 'desempregado' => $m->opcoes($unemployedRange) ? true : null];
            $parent['idade'] = $this->idade($m->resposta($kinship === 'MAE' ? 'B11:F11' : 'K11:N11'));
            if (NormalizadorFicha::nome($name) === NormalizadorFicha::nome($guardian['nome']) && $birth === $guardian['data_nascimento']) {
                $guardian['profissao'] = $parent['profissao'];
                $guardian['desempregado'] = $parent['desempregado'];
            } else {
                $parents[] = $parent;
            }
        }
        $answers = [];
        foreach (self::ANAMNESE as $key => [$label, $range, $options]) {
            $value = $options ? $this->opcao($a, $range, $options, $key === 'responsavel_rotina') : $this->respostaAnamnese($a, $range);
            // These answers continue at the left edge of the following rows.
            $continuations = ['queixas_problemas_escola' => 'C62:BH65', 'fator_marcante' => 'C101:BH103', 'relacao_familiares' => 'C106:BH107', 'relacao_colegas' => 'C120:BH120'];
            if (isset($continuations[$key])) {
                $value = trim(($value ?? '').' '.($a->texto($continuations[$key]) ?? '')) ?: null;
            }
            if ($value !== null) {
                $answers[$key] = $value;
            } else {
                $warnings[] = $a->origem($range).": {$key} não informado.";
            }
        }
        foreach (['caracteristicas_crianca' => ['AC79:BH81', ['Coragem', 'Agitação', 'Organização', 'Distração', 'Esperteza', 'Falta de Disciplina']], 'dificuldades_especificas' => ['T91:BH91', ['Motora', 'Fala', 'visao', 'Audição']]] as $key => [$range, $options]) {
            $selected = [];
            foreach ($a->opcoes($range) as $marked) {
                foreach ($options as $option) {
                    if (str_starts_with(NormalizadorFicha::nome($marked), NormalizadorFicha::nome($option === 'visao' ? 'Visão' : $option))) {
                        $selected[] = $option;
                    }
                }
            }
            if ($selected) {
                $answers[$key] = array_values(array_unique($selected));
            } else {
                $warnings[] = $a->origem($range).": {$key} sem marcações.";
            }
        }
        $metadata = ['respondido_por' => $a->texto('K9:AK9'), 'data_ficha' => null];
        try {
            $metadata['data_ficha'] = NormalizadorFicha::data($a->valor('AO9'), $book->getExcelCalendar());
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['arquivo' => $a->origem('AO9').': '.$e->getMessage()]);
        }
        if ($metadata['respondido_por']) {
            $answers['respondido_por'] = $metadata['respondido_por'];
        }
        if ($metadata['data_ficha']) {
            $answers['data_preenchimento'] = $metadata['data_ficha'];
        }
        $warnings[] = 'Documentos anexados dispensados nesta migração. Consentimento LGPD não informado no modelo.';
        $warnings[] = '1.Matrícula!B46:V68 e 3.Acompanhamento: conteúdo preservado somente no Excel original.';
        $warnings[] = '2.Anamnese!C72:BH73: gestação/parto sem campo equivalente; preservado no Excel original.';

        return compact('child', 'guardian', 'housing', 'contacts', 'family', 'parents', 'answers', 'metadata', 'warnings');
    }

    private function opcao(CelulasFicha $sheet, string $range, array $options, bool $multipla = false): ?string
    {
        $found = [];
        foreach ($sheet->opcoes($range) as $selected) {
            // Longest labels first: "Mãe e Pai" must not match "Mãe".
            uasort($options, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            foreach ($options as $value => $label) {
                if (str_starts_with(NormalizadorFicha::nome($selected), NormalizadorFicha::nome($label))) {
                    $found[] = (string) $value;
                    break;
                }
            }
        }
        $found = array_unique($found);
        if (! $multipla && count($found) > 1) {
            throw ValidationException::withMessages(['arquivo' => $sheet->origem($range).': mais de uma opção marcada.']);
        }

        return $found ? implode(', ', $found) : null;
    }

    private function booleano(CelulasFicha $sheet, string $range): ?bool
    {
        $value = $this->opcao($sheet, $range, ['sim' => 'Sim', 'nao' => 'Não']);

        return $value === null ? null : $value === 'sim';
    }

    private function simNaoTexto(mixed $value): ?bool
    {
        return match (NormalizadorFicha::nome((string) $value)) {
            'SIM' => true, 'NAO' => false, default => null
        };
    }

    private function parentesco(?string $value): ?string
    {
        return $value ? NormalizadorFicha::nome($value) : null;
    }

    private function idade(mixed $value): ?int
    {
        return preg_match('/^\s*(\d{1,3})(?:\s*ANOS?)?\s*$/iu', (string) $value, $match) ? (int) $match[1] : null;
    }

    private function respostaAnamnese(CelulasFicha $sheet, string $range): ?string
    {
        $text = $sheet->texto($range);
        if ($text === null) {
            return null;
        }
        if (! preg_match('/(?<![\pL\pN])[xX](?![\pL\pN])|\bSim\s*[.,]?\s*(?:Qual|Quais|Quem)\s*\?/iu', $text)) {
            return trim($text) ?: null;
        }
        $selected = $sheet->opcoes($range);
        // Remove only fixed option cells, preserving negatives inside typed explanations.
        $parts = [];
        foreach ($sheet->partes($range) as $part) {
            if (preg_match('/^(?:[xX]|\(\s*[xX]?\s*\)|(?:NÃO|SIM)(?:\s*[.,]?\s*(?:Qual|Quais|Quem))?\s*[?:.]?|(?:Qual|Quais|Quem)\s*\?)$/iu', trim($part))) {
                continue;
            }
            $part = preg_replace('/\(\s*[xX]?\s*\)\s*(?:NÃO|SIM)(?:\s*[.,]?\s*(?:Qual|Quais|Quem))?\s*[?:.]?/iu', '', $part);
            if (trim($part) !== '') {
                $parts[] = trim($part);
            }
        }
        $text = trim(implode(' ', $parts));
        $negative = $selected && str_starts_with(NormalizadorFicha::nome($selected[0]), 'NAO');

        return $text !== '' ? ($negative ? 'Não. ' : '').$text : ($selected ? ($negative ? 'Não' : 'Sim') : null);
    }
}
