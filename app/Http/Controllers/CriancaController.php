<?php

namespace App\Http\Controllers;

use App\Models\Crianca;
use App\Services\CriancaDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CriancaController extends Controller
{
    public function destroy(Request $request, Crianca $crianca, CriancaDeletionService $deletion): RedirectResponse
    {
        $request->validate(['confirmacao' => 'required|accepted']);

        $complete = $deletion->delete($crianca, $request->user());

        return redirect()->route('pesquisa.index')->with(
            $complete ? 'success' : 'error',
            $complete
                ? 'Criança e dados vinculados excluídos definitivamente.'
                : 'O cadastro foi excluído, mas houve falha na remoção de anexos. Solicite ao suporte a limpeza dos arquivos pendentes.'
        );
    }
}
