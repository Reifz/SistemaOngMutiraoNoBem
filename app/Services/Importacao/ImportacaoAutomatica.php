<?php

namespace App\Services\Importacao;

use App\Models\AnoLetivo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class ImportacaoAutomatica
{
    public function preparar(\PhpOffice\PhpSpreadsheet\Spreadsheet $book): array
    {
        $data = app(MapeadorFicha::class)->mapear($book, true);
        $history = [];
        foreach ($data['issues'] as $issue) {
            if ($issue['sugestao'] === null) {
                throw ValidationException::withMessages(['arquivo' => $issue['origem'].': '.$issue['motivo']]);
            }
            $value = $issue['tipo'] === 'omission' ? null : $issue['sugestao'];
            if ($issue['tipo'] === 'omission') {
                unset($data['parents'][explode('.', $issue['campo'])[1]]);
            } else {
                Arr::set($data, $issue['campo'], $value);
            }
            $history[] = $issue + ['acao' => 'automatico', 'adotado' => $value, 'data' => now()->toIso8601String()];
        }
        $clinical = array_filter(Arr::except($data['answers'], ['respondido_por', 'data_preenchimento', '_importacao']), fn ($value) => $value !== null && $value !== '' && $value !== []);
        $data['anamnese_pendente'] = ! $clinical;
        return ['data' => $data, 'decisoes' => $history];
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
            'usuario_id' => $admin->id, 'data' => now()->toIso8601String(),
        ];
        return app(ImportadorCrianca::class)->importar($file, $year, $period, $admin, $data, $report, bin2hex(random_bytes(32)).'.xlsx');
    }
}
