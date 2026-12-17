<?php

namespace App\Http\Controllers;

use App\Models\AnoLetivo;
use App\Services\Importacao\ImportacaoAutomatica;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ImportacaoCriancaController extends Controller
{
    public function index()
    {
        return view('importacao.criancas', ['anos' => AnoLetivo::orderByDesc('ano')->get()]);
    }

    public function store(Request $request, ImportacaoAutomatica $importer)
    {
        $validated = $request->validate([
            'ano_letivo_id' => 'required|integer|exists:anos_letivos,id',
            'periodo' => 'required|in:Manha,Tarde',
            'arquivo' => 'required|file|extensions:xlsx|mimes:xlsx|max:5120',
        ]);
        try {
            $result = $importer->importar($request->file('arquivo'), AnoLetivo::findOrFail($validated['ano_letivo_id']), $validated['periodo'], $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput($request->only('ano_letivo_id', 'periodo'))->withErrors(['arquivo' => 'A importação falhou e nenhum cadastro foi gravado. Tente novamente ou contate o administrador.']);
        }

        return redirect()->route('importacao.criancas.index')->with('importacao', [
            'id' => $result['crianca']->id, 'nome' => $result['crianca']->nome, 'avisos' => $result['avisos'],
            'anamnese_pendente' => $result['crianca']->dados_importacao['anamnese_pendente'] ?? false,
            'conflitos_documentos' => $result['crianca']->dados_importacao['conflitos_documentos'] ?? [],
        ]);
    }
}
