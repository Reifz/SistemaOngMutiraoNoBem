<?php

namespace App\Services\Importacao;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class LeitorFichaExcel
{
    public function ler(string $path): Spreadsheet
    {
        try {
            // Limit expanded ZIP size as well as the compressed upload size.
            $zip = new \ZipArchive;
            if ($zip->open($path) !== true) {
                throw new \RuntimeException('Arquivo inválido.');
            }
            try {
                $size = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $size += $zip->statIndex($i)['size'];
                }
                if ($size > 40 * 1024 * 1024) {
                    throw new \RuntimeException('Conteúdo descompactado muito grande.');
                }
            } finally {
                $zip->close();
            }
            $reader = new Xlsx;
            if (! $reader->canRead($path)) {
                throw new \RuntimeException('Formato inválido.');
            }
            foreach ($reader->listWorksheetInfo($path) as $info) {
                if ($info['totalRows'] > 300 || $info['totalColumns'] > 100) {
                    throw new \RuntimeException('Dimensões incompatíveis com uma ficha.');
                }
            }
            // Keep date formats and merged cells. Never calculate uploaded formulas.
            $reader->setReadDataOnly(false);
            $reader->setReadEmptyCells(false);
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['arquivo' => 'Não foi possível ler o .xlsx. Utilize o modelo de ficha, sem proteção e dentro dos limites permitidos.']);
        }

        return $book;
    }
}
