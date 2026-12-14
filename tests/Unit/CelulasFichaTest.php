<?php

namespace Tests\Unit;

use App\Services\Importacao\CelulasFicha;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

class CelulasFichaTest extends TestCase
{
    public function test_unknown_text_is_null_in_plain_rich_and_labeled_cells(): void
    {
        $book = new Spreadsheet;
        try {
            $sheet = $book->getActiveSheet();
            $cells = new CelulasFicha($sheet);
            foreach (['NÃO SABE', 'não sabe', 'NAO SABE', "  Não \t sabe  "] as $text) {
                $sheet->setCellValue('A1', $text);
                $this->assertNull($cells->valor('A1'));
                $this->assertNull($cells->texto('A1'));
                $sheet->setCellValue('A1', 'RG: '.$text);
                $this->assertNull($cells->resposta('A1'));
            }
            $rich = new RichText;
            $rich->createTextRun('NÃO SABE')->getFont()->setBold(true);
            $sheet->setCellValue('A1', $rich);
            $this->assertNull($cells->valor('A1'));
            $sheet->setCellValue('A1', 'NÃO');
            $sheet->setCellValue('B1', 'SABE');
            $this->assertNull($cells->texto('A1:B1'));
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_narratives_containing_the_phrase_remain_unchanged(): void
    {
        $book = new Spreadsheet;
        try {
            $sheet = $book->getActiveSheet();
            $cells = new CelulasFicha($sheet);
            foreach (['Não sabe ler', 'A mãe não sabe informar a data.', 'NÃO', '0'] as $text) {
                $sheet->setCellValue('A1', $text);
                $this->assertSame($text, $cells->texto('A1'));
            }
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
