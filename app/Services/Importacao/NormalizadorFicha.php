<?php

namespace App\Services\Importacao;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class NormalizadorFicha
{
    public static function renda(string $text): array
    {
        $text = trim($text);
        $result = ['valor' => null, 'observacao' => $text, 'duvida' => true];
        if (preg_match('/^(?:R\$\s*)?(\d{1,3}(?:\.\d{3})+)\.(\d{2})(\s+.+)?$/u', $text, $money)) {
            $text = str_replace('.', '', $money[1]).'.'.$money[2].($money[3] ?? '');
        }
        if (preg_match('/^(?:R\$\s*)?(\d{1,3}(?:\.\d{3})*(?:,\d{2})?|\d+(?:[.,]\d{2})?)(?:\s+(.+))?$/u', $text, $m)) {
            $number = $m[1];
            $value = str_contains($number, ',') ? str_replace(',', '.', str_replace('.', '', $number))
                : (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $number) ? str_replace('.', '', $number) : $number);
            if (! isset($m[2]) || (! preg_match('/\d/u', $m[2])
                && ! preg_match('/\b(SALARIOS?|MINIMOS?|SM|OU MAIS|APROXIMADAMENTE)\b/u', self::nome($m[2])))) {
                return ['valor' => $value, 'observacao' => $m[2] ?? null, 'duvida' => false];
            }
        }
        return $result;
    }
    public static function valorInformado(mixed $value): mixed
    {
        return is_string($value) && self::nome($value) === 'NAO SABE' ? null : $value;
    }

    public static function nome(?string $value): string
    {
        return Str::upper(Str::ascii(preg_replace('/\s+/u', ' ', trim($value ?? ''))));
    }

    public static function documento(?string $value, ?int $tamanho = null): ?string
    {
        $digits = preg_replace('/\D/', '', $value ?? '');

        return $digits === '' ? null : ($tamanho ? str_pad($digits, $tamanho, '0', STR_PAD_LEFT) : $digits);
    }

    public static function inteiro(mixed $value, int $maximo = 2147483647): ?int
    {
        $text = trim((string) self::valorInformado($value));
        if ($text === '') {
            return null;
        }

        preg_match_all('/[+-]?\d+(?:[.,]\d+)*/u', $text, $matches);
        if (count($matches[0]) !== 1 || ! ctype_digit($matches[0][0])) {
            throw new \InvalidArgumentException('Informe um único número inteiro não negativo, com ou sem texto (ex.: 4 pessoas).');
        }
        $digits = ltrim($matches[0][0], '0') ?: '0';
        $limit = (string) $maximo;
        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new \InvalidArgumentException('Número inteiro fora do intervalo permitido.');
        }

        return (int) $digits;
    }

    public static function data(mixed $value, int $calendar = Date::CALENDAR_WINDOWS_1900): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_string($value)) {
            $value = str_replace(['o', 'O'], '0', trim($value));
            $value = preg_replace('/(?<=\d)²(?=\d{4}$)/u', '/', $value);
        }
        if (is_numeric($value)) {
            if ($value < 1 || $value > 100000) {
                throw new \InvalidArgumentException('Data numérica fora do intervalo permitido.');
            }
            $previous = Date::getExcelCalendar();
            try {
                Date::setExcelCalendar($calendar);

                return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } finally {
                Date::setExcelCalendar($previous);
            }
        }
        $formats = match (true) {
            (bool) preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', trim((string) $value)) => ['!d/m/Y'],
            (bool) preg_match('/^\d{1,2}\/\d{1,2}\/\d{2}$/', trim((string) $value)) => ['!d/m/y'],
            (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $value)) => ['!Y-m-d'],
            default => [],
        };
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, trim((string) $value));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date && (! $errors || (! $errors['warning_count'] && ! $errors['error_count']))) {
                return $date->format('Y-m-d');
            }
        }
        throw new \InvalidArgumentException('Data inválida; utilize dd/mm/aaaa ou uma data do Excel.');
    }
}
