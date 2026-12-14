<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class FichaExcelFactory
{
    /** A fictional workbook with the supplied layout, independent of personal source data. */
    public static function arquivo(array $matricula = [], array $anamnese = []): UploadedFile
    {
        $book = new Spreadsheet;
        $m = $book->getActiveSheet()->setTitle('1.Matrícula');
        $a = $book->createSheet()->setTitle('2.Anamnese');
        $book->createSheet()->setTitle('3.Acompanhamento')->setCellValue('A1', 'ACOMPANHAMENTO INDIVIDUAL');
        $values = [
            'B4' => 'Nome da Cça/Adol: Criança Fictícia Silva', 'S4' => 'Sexo: ( )F ( X )M',
            'B5' => 'Cor / Raça (a): Parda', 'F5' => 'Data de Nascimento: 21/08/2018',
            'B6' => 'Data de Inscrição: 25/09/2024', 'F6' => 'Data de Matrícula: 09/10/2024',
            'B7' => 'Está na Escola: (X) Sim ( ) Não', 'F7' => 'Nome completo da Escola: Escola Fictícia', 'S7' => '( ) Estadual ( X ) Municipal',
            'B8' => 'Série / Ano: 1º ano', 'G8' => 'Período: ( ) Manhã (X) Tarde', 'K8' => 'Certidão de Nascimento:', 'S8' => 'Folha:', 'U8' => 'Livro:',
            'B9' => 'CPF: 012.345.678-90', 'G9' => 'RG:', 'K9' => 'Pessoa com deficiência ( ) Sim (X) Não', 'O9' => 'Naturalidade (Município/Estado): São Paulo - SP',
            'B10' => 'Mãe: Responsável Fictícia Silva', 'M10' => 'Pai: Responsável Fictício Souza',
            'G11' => 'Data de Nascimento: 04/07/1990', 'O11' => 'Data de Nascimento: 05/11/1991',
            'B12' => 'Profissão Mãe: Autônoma', 'J12' => '( ) Desempregada', 'M12' => 'Profissão Pai: Professor', 'S12' => '( ) Desempregado',
            'B13' => 'Endereço: Rua Fictícia, 123', 'O13' => 'Complemento: Casa 2', 'B14' => 'CEP: 01234567', 'G14' => 'Bairro: Centro', 'L14' => 'Ponto de Referência: Praça',
            'B15' => 'Situação Habitacional: ( )Cortiço (X)Comunidade ( )Loteamento ( )Outro', 'L15' => 'Nº de cômodos: 3', 'O15' => 'Nº de moradores: 4', 'B16' => 'Condições de Moradia: ( )Própria (X)Alugada ( )Cedida',
            'B18' => 'Celular: 11999999999 MÃE', 'G18' => 'Residência:', 'K18' => 'Trabalho:', 'O18' => 'Outro 1: 11888888888 PAI', 'S18' => 'Outro 2:', 'B19' => 'Recado:', 'G19' => 'Pessoa de Contato:',
            'C22' => 'Nome', 'C23' => 'Familiar Fictício', 'J23' => Date::PHPToExcel(new \DateTimeImmutable('2020-05-10')), 'L23' => 'IRMÃO', 'M23' => 'Infantil', 'N23' => 'SIM', 'S23' => '1.500,25',
            'C24' => 'Familiar Fictícia', 'J24' => '31/08/23', 'L24' => 'IRMÃ', 'N24' => 'NÃO',
            'B39' => 'Nome do Responsável: Responsável Fictícia Silva', 'O39' => 'Grau de parentesco: MÃE', 'B40' => 'Estado Civil: ( )Solteiro (X)Casado', 'O40' => 'Data de Nascimento: 04/07/1990',
            'B41' => 'Grau de Instrução: Analfabeto ( ) Ensino Fundamental: ( )Completo ( )Incompleto Ensino Médio: (X)Completo ( )Incompleto',
            'B42' => 'TEM CADASTRO ÚNICO (X) SIM ( ) NÃO', 'L42' => 'CPF: 001.234.567-89', 'O42' => 'RG: 12345-6',
            'B43' => 'Recebe Programa de Transferência de Renda? ( ) Não. ( ) Sim, qual? (X) Bolsa Família', 'B44' => 'Recebe Benefício de Prestação Continuada? (X) Não. ( ) Sim, qual?',
            'B48' => 'Demanda fictícia preservada no original.',
        ];
        foreach (array_replace($values, $matricula) as $cell => $value) {
            $m->setCellValue($cell, $value);
        }
        $m->mergeCells('B4:O4');
        $m->getStyle('J23')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $questions = [
            'B2' => 'Anamnese Mutirão no Bem', 'B85' => 'HISTÓRICO CLÍNICO', 'C47' => 'Entrou com que idade na escola?',
            'K9' => 'Responsável Fictícia Silva', 'AO9' => Date::PHPToExcel(new \DateTimeImmutable('2024-10-10')),
            'C20' => 'Tem apelidos?', 'L20' => 'X', 'M20' => 'NÃO', 'W20' => 'SIM', 'Y20' => 'Quais?',
            'C30' => 'Quem é o responsável que está à frente da rotina da criança?', 'AB30' => 'X', 'AC30' => 'Mãe', 'AG30' => 'Pai', 'AK30' => 'Mãe e Pai', 'AQ30' => 'Outros:',
            'C34' => 'Tem parentes por perto?', 'T34' => 'Sim', 'X34' => 'X', 'Y34' => 'Não',
            'C36' => 'Situação dos pais:', 'K36' => 'X', 'L36' => 'Casados', 'S36' => 'União Estável', 'AA36' => 'Separados', 'AI36' => 'Outro:',
            'Q47' => '5 ANOS', 'C49' => 'Frequentou a Educação Infantil?', 'P49' => 'X', 'Q49' => 'Não', 'U49' => 'Sim',
            'C59' => 'Como a criança é na escola?', 'O59' => 'Não gosta de barulho, mas participa.',
            'C61' => 'Enfrenta queixas na escola?', 'AK61' => 'Participa das atividades', 'C62' => 'com os colegas.',
            'AC79' => 'X', 'AD79' => 'Coragem', 'AK79' => 'Agitação', 'AQ79' => 'Organização', 'AC81' => 'X', 'AD81' => 'Distração', 'AK81' => 'Esperteza', 'AQ81' => 'Falta de Disciplina',
            'C87' => 'Realiza tratamento?', 'AP87' => 'Não', 'AS87' => 'X', 'AT87' => 'Sim. Qual?', 'AW87' => 'Fonoaudiologia',
            'C91' => 'Dificuldades?', 'U91' => 'Motora', 'X91' => 'X', 'Y91' => 'Fala', 'AA91' => 'Visão', 'AF91' => 'Audição',
        ];
        foreach (array_replace($questions, $anamnese) as $cell => $value) {
            $a->setCellValue($cell, $value);
        }
        $a->getStyle('AO9')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $path = tempnam(sys_get_temp_dir(), 'ficha-test-');
        try {
            (new Xlsx($book))->save($path);

            return UploadedFile::fake()->createWithContent('ficha-ficticia.xlsx', file_get_contents($path));
        } finally {
            unlink($path);
            $book->disconnectWorksheets();
        }
    }
}
