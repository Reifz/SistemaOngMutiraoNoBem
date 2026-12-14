<?php

namespace App\Services\Importacao;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CelulasFicha
{
    public function __construct(public readonly Worksheet $sheet) {}

    public function valor(string $address): mixed
    {
        $cell = $this->sheet->getCell($address);
        if ($cell->isFormula()) {
            throw ValidationException::withMessages(['arquivo' => $this->origem($address).': fórmulas não são aceitas nos campos importados. Substitua por valores.']);
        }
        $value = $cell->getValue();
        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        // Formatted numbers retain leading zeroes in documents.
        return is_numeric($value) && ! Date::isDateTime($cell)
            ? $cell->getFormattedValue() : $value;
    }

    public function origem(string $address): string
    {
        return $this->sheet->getTitle().'!'.$address;
    }

    public function texto(string $range): ?string
    {
        $parts = $this->partes($range);

        return $parts ? implode(' ', $parts) : null;
    }

    public function partes(string $range): array
    {
        $parts = [];
        foreach ($this->sheet->getCellCollection()->getCoordinates() as $address) {
            if ($this->sheet->getCell($address)->isInRange($range)) {
                $value = trim((string) $this->valor($address));
                if ($value !== '') {
                    $parts[$address] = $value;
                }
            }
        }
        uksort($parts, function ($a, $b) {
            [$ca, $ra] = Coordinate::coordinateFromString($a);
            [$cb, $rb] = Coordinate::coordinateFromString($b);

            return ($ra <=> $rb) ?: (Coordinate::columnIndexFromString($ca) <=> Coordinate::columnIndexFromString($cb));
        });

        return $parts;
    }

    public function resposta(string $range): ?string
    {
        $text = $this->texto($range);
        if ($text === null) {
            return null;
        }
        $colon = mb_strpos($text, ':');

        return trim($colon === false ? $text : mb_substr($text, $colon + 1)) ?: null;
    }

    /** Marked options can be inline (X) or an X before a label in the next cell. */
    public function opcoes(string $range): array
    {
        $text = $this->texto($range) ?? '';
        preg_match_all('/(?:\(\s*[xX]\s*\)|(?<![\pL\pN])[xX](?![\pL\pN]))\s*([^()]+?)(?=\(|(?<![\pL\pN])[xX](?![\pL\pN])|$)/u', $text, $matches);

        return array_map(fn ($v) => trim($v), $matches[1]);
    }
}
