<?php

namespace App\Http\Controllers;

use App\Models\AnoLetivo;
use App\Services\Importacao\RevisaoImportacao;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ImportacaoCriancaController extends Controller
{
    public function index()
    {
        return view('importacao.criancas', ['anos' => AnoLetivo::orderByDesc('ano')->get()]);
    }

    public function store(Request $request, RevisaoImportacao $reviews)
    {
        $validated = $request->validate([
            'ano_letivo_id' => 'required|integer|exists:anos_letivos,id',
            'periodo' => 'required|in:Manha,Tarde',
            'arquivo' => 'required|file|extensions:xlsx|mimes:xlsx|max:5120',
        ]);
        try {
            $token = $reviews->criar($request->file('arquivo'), $validated['ano_letivo_id'], $validated['periodo'], $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput($request->only('ano_letivo_id', 'periodo'))->withErrors(['arquivo' => 'A importação falhou e nenhum cadastro foi gravado. Tente novamente ou contate o administrador.']);
        }

        return redirect()->route('importacao.criancas.revisao', $token);
    }

    public function show(Request $request, string $token, RevisaoImportacao $reviews)
    {
        return view('importacao.revisao', ['revisao' => $reviews->consultar($token, $request->user()), 'token' => $token]);
    }

    public function confirmar(Request $request, string $token, RevisaoImportacao $reviews)
    {
        $input = $request->validate([
            'decisoes' => 'sometimes|array', 'decisoes.*' => 'array',
            'decisoes.*.acao' => 'required|in:aceitar,corrigir,pendente',
            'decisoes.*.valor' => 'nullable|string|max:1000',
            'anamnese_pendente' => 'sometimes|boolean',
        ]);
        try {
            $result = $reviews->confirmar($token, $request->user(), $input['decisoes'] ?? [], $request->boolean('anamnese_pendente'));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->withErrors(['arquivo' => 'Não foi possível finalizar a confirmação. A revisão foi preservada: tente novamente para consultar ou concluir a operação.']);
        }
        return redirect()->route('importacao.criancas.index')->with('importacao', [
            'id' => $result['crianca']->id, 'nome' => $result['crianca']->nome, 'avisos' => $result['avisos'],
            'anamnese_pendente' => $result['crianca']->dados_importacao['anamnese_pendente'] ?? false,
        ]);
    }

    public function cancelar(Request $request, string $token, RevisaoImportacao $reviews)
    {
        $reviews->cancelar($token, $request->user());
        return redirect()->route('importacao.criancas.index')->with('success', 'Revisão cancelada. Nenhum cadastro foi gravado.');
    }
}
