<?php

namespace App\Services\Importacao;

use App\Models\AnoLetivo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

class ImportacaoAutomatica
{
    public function preparar(\PhpOffice\PhpSpreadsheet\Spreadsheet $book): array
    {
        $data = app(MapeadorFicha::class)->mapear($book, true);
        return app(RecuperadorFicha::class)->recuperar($data);
    }

    public function importar(UploadedFile $file, AnoLetivo $year, string $period, User $admin): array
    {
        abort_unless($admin->ativo && $admin->isAdmin(), 403);
        $book = app(LeitorFichaExcel::class)->ler($file->getRealPath());
        try {
            ['data' => $data, 'decisoes' => $history] = $this->preparar($book);
        } finally {
            $book->disconnectWorksheets();
        }
        foreach ($history as &$decision) {
            $decision['usuario_id'] = $admin->id;
        }
        unset($decision);
        $report = [
            'arquivo' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', $file->getRealPath()),
            'originais' => $data['originals'], 'decisoes' => $history,
            'adotados' => Arr::only($data, ['child', 'guardian', 'parents', 'housing', 'family', 'contacts', 'answers']),
            'avisos' => $data['warnings'], 'anamnese_pendente' => $data['anamnese_pendente'],
            'nascimento_provisorio' => $data['nascimento_provisorio'] ? $data['child']['data_nascimento'] : null,
            'usuario_id' => $admin->id, 'data' => now()->toIso8601String(),
        ];
        return app(ImportadorCrianca::class)->importar($file, $year, $period, $admin, $data, $report, bin2hex(random_bytes(32)).'.xlsx');
    }
}
