<?php

namespace App\Services\Importacao;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class NormalizadorFicha
{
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

    public static function data(mixed $value, int $calendar = Date::CALENDAR_WINDOWS_1900): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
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
