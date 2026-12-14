<?php

namespace Tests\Unit;

use App\Services\Importacao\NormalizadorFicha;
use PHPUnit\Framework\TestCase;

class NormalizadorFichaTest extends TestCase
{
    public function test_extracts_one_integer_from_text_and_preserves_unknowns_and_zero(): void
    {
        foreach ([
            ['4 cômodos', 4], ['moram 5 pessoas', 5], ['idade aproximada de 44 anos', 44],
            ['total: 06 moradores', 6], ['3pessoas', 3], [0, 0], ['0 moradores', 0],
            ['2147483647 pessoas', 2147483647], [null, null], ['', null], ['NÃO SABE', null],
        ] as [$input, $expected]) {
            $this->assertSame($expected, NormalizadorFicha::inteiro($input));
        }
    }

    public function test_ambiguous_decimal_negative_and_out_of_range_values_are_rejected(): void
    {
        foreach (['4 ou 5 moradores', '2 adultos e 3 crianças', '4,5 pessoas', '4.5', '-4 cômodos', 'sem número', '2147483648 pessoas', '9999999999999999999999'] as $input) {
            try {
                NormalizadorFicha::inteiro($input);
                $this->fail('Deveria rejeitar: '.$input);
            } catch (\InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function test_age_limit_is_checked_without_truncating_the_number(): void
    {
        $this->assertSame(44, NormalizadorFicha::inteiro('tem 44 anos', 999));
        $this->expectException(\InvalidArgumentException::class);
        NormalizadorFicha::inteiro('1000 anos', 999);
    }

    public function test_money_separates_explanations_and_does_not_guess_malformed_or_relative_values(): void
    {
        foreach (['2.000,00 trabalho informal' => '2000.00', '1500.25' => '1500.25', 'R$ 2.500,00' => '2500.00', '0' => '0', '2.000.00' => '2000.00', '2.500.00' => '2500.00', 'R$ 2.000.00' => '2000.00', '1.234.567.89' => '1234567.89', '2.000.00 trabalho informal' => '2000.00'] as $input => $value) {
            $result = NormalizadorFicha::renda((string) $input);
            $this->assertFalse($result['duvida']);
            $this->assertSame($value, $result['valor']);
        }
        $this->assertSame('trabalho informal', NormalizadorFicha::renda('2.000.00 trabalho informal')['observacao']);
        foreach (['1.000.00' => '1000.00', '1.000.000' => '1000000', '2.000.000' => '2000000', 'R$ 2.000.000' => '2000000', '2.500.000' => '2500000', '2.000.000,00' => '2000000.00'] as $input => $expected) {
            $this->assertSame($expected, NormalizadorFicha::renda($input)['valor']);
            $this->assertFalse(NormalizadorFicha::renda($input)['duvida']);
        }
        foreach (['2.00.00' => null, '2.000.0000' => null, '2.000.00 e 500 de ajuda' => null, '1 salário mínimo' => null, '1500 e 500 de ajuda' => null, '-200' => null] as $input => $suggestion) {
            $result = NormalizadorFicha::renda($input);
            $this->assertTrue($result['duvida']);
            $this->assertSame($suggestion, $result['valor']);
        }
    }

    public function test_dates_correct_letter_o_and_the_separator_typo_without_accepting_invalid_dates(): void
    {
        foreach (['O9/02/2024' => '2024-02-09', 'o9/o2/2o24' => '2024-02-09', '02/09²2009' => '2009-09-02'] as $input => $expected) {
            $this->assertSame($expected, NormalizadorFicha::data($input));
        }
        $this->expectException(\InvalidArgumentException::class);
        NormalizadorFicha::data('31/o2/2020');
    }
}
