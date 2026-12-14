<?php

namespace App\Http\Controllers;

use App\Models\Turma;
use App\Models\Crianca;
use App\Models\LogAuditoria;
use App\Models\Matricula;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TurmaController extends Controller
{
    /**
     * Lista todas as turmas.
     */
    public function index()
    {
        $turmas = Turma::withCount('criancas')->get();
        return view('turmas.index', compact('turmas'));
    }

    /**
     * Exibe o formulário de criação de turma.
     */
    public function create()
    {
        return view('turmas.create');
    }

    /**
     * Salva uma nova turma.
     */
    public function store(Request $request)
    {
        $request->validate([
            'nome' => 'required|string|max:255',
            'turno' => 'required|string',
            'capacidade' => 'required|integer|min:1',
            'idade_minima' => 'nullable|integer|min:0',
            'idade_maxima' => 'nullable|integer|min:0',
            'ativa' => 'boolean',
        ]);

        $turma = Turma::create($request->all());

        LogAuditoria::create([
            'usuario_id' => Auth::id(),
            'acao' => "Turmas: Criou nova turma",
            'tabela_afetada' => 'turmas',
            'registro_id' => $turma->id,
            'detalhes' => "Turma {$turma->nome} criada.",
            'data_hora' => now()
        ]);

        return redirect()->route('turmas.index')->with('success', 'Turma criada com sucesso!');
    }

    /**
     * Exibe os detalhes de uma turma e a lista de alunos alocados.
     */
    public function show($id)
    {
        $turma = Turma::with('criancas.responsavel')->findOrFail($id);
        
        // Crianças disponíveis para alocação (Status: ANAMNESE_CONCLUIDA ou REMATRICULADA e sem turma)
        $criancasDisponiveis = Crianca::whereHas('matriculas', function ($query) {
            $query->whereHas('anoLetivo', fn ($year) => $year->where('status_ativo', true))
                ->whereIn('status', ['ANAMNESE_CONCLUIDA', 'REMATRICULADA'])->whereNull('turma_id');
        })->get();

        return view('turmas.show', compact('turma', 'criancasDisponiveis'));
    }

    /**
     * Aloca uma criança na turma.
     */
    public function alocar(Request $request, $id)
    {
        $request->validate([
            'crianca_id' => 'required|exists:criancas,id',
        ]);

        $resultado = DB::transaction(function () use ($request, $id) {
            $turma = Turma::query()->lockForUpdate()->findOrFail($id);
            $crianca = Crianca::query()->lockForUpdate()->findOrFail($request->integer('crianca_id'));

            $matriculaAtiva = $crianca->matriculas()
                ->whereHas('anoLetivo', fn ($year) => $year->where('status_ativo', true))
                ->lockForUpdate()->first();
            if (!$matriculaAtiva) {
                return ['error' => 'A criança não possui matrícula no ano letivo ativo.'];
            }

            if (!$turma->ativa) {
                return ['error' => 'Não é possível alocar crianças em uma turma inativa.'];
            }

            if ($crianca->turma_id !== null) {
                return ['error' => 'A criança já está alocada em uma turma.'];
            }

            if (!in_array($crianca->status, ['ANAMNESE_CONCLUIDA', 'REMATRICULADA'], true)) {
                return ['error' => 'A criança ainda não está apta para alocação em turma.'];
            }

            if (($turma->idade_minima !== null && $crianca->idade < $turma->idade_minima)
                || ($turma->idade_maxima !== null && $crianca->idade > $turma->idade_maxima)) {
                return ['error' => 'A idade da criança não atende aos limites desta turma.'];
            }

            if ($turma->criancas()->count() >= $turma->capacidade) {
                return ['error' => 'Esta turma já atingiu a capacidade máxima.'];
            }

            $crianca->update(['turma_id' => $turma->id, 'status' => 'EM_TURMA']);
            $crianca->matriculas()->whereHas('anoLetivo', fn ($query) => $query->where('status_ativo', true))
                ->update(['turma_id' => $turma->id, 'status' => 'EM_TURMA']);

            LogAuditoria::create([
                'usuario_id' => Auth::id(),
                'acao' => "Turmas: Alocou criança",
                'tabela_afetada' => 'criancas',
                'registro_id' => $crianca->id,
                'detalhes' => "Criança {$crianca->nome} alocada na turma {$turma->nome}.",
                'data_hora' => now()
            ]);

            return ['crianca' => $crianca];
        });

        if (isset($resultado['error'])) {
            return redirect()->back()->with('error', $resultado['error']);
        }

        $crianca = $resultado['crianca'];

        return redirect()->back()->with('success', "Criança {$crianca->nome} alocada com sucesso!");
    }

    /**
     * Remove uma criança da turma.
     */
    public function removerCrianca(Request $request, $id)
    {
        $request->validate([
            'crianca_id' => 'required|exists:criancas,id',
        ]);

        $turma = Turma::findOrFail($id);
        $crianca = $turma->criancas()->findOrFail($request->integer('crianca_id'));

        DB::transaction(function () use ($turma, $crianca) {
            $crianca->update(['turma_id' => null, 'status' => 'ANAMNESE_CONCLUIDA']);
            $crianca->matriculas()->whereHas('anoLetivo', fn ($query) => $query->where('status_ativo', true))
                ->update(['turma_id' => null, 'status' => 'ANAMNESE_CONCLUIDA']);

            LogAuditoria::create([
                'usuario_id' => Auth::id(),
                'acao' => "Turmas: Removeu criança da turma",
                'tabela_afetada' => 'criancas',
                'registro_id' => $crianca->id,
                'detalhes' => "Criança {$crianca->nome} removida da turma {$turma->nome}.",
                'data_hora' => now()
            ]);
        });

        return redirect()->back()->with('success', "Criança removida da turma com sucesso!");
    }

    /**
     * Exibe o formulário de edição de turma.
     */
    public function edit($id)
    {
        $turma = Turma::findOrFail($id);
        return view('turmas.edit', compact('turma'));
    }

    /**
     * Atualiza os dados de uma turma.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'nome' => 'required|string|max:255',
            'turno' => 'required|string',
            'capacidade' => 'required|integer|min:1',
            'idade_minima' => 'nullable|integer|min:0',
            'idade_maxima' => 'nullable|integer|min:0',
            'ativa' => 'boolean',
        ]);

        $turma = Turma::findOrFail($id);
        $turma->update($request->all());

        LogAuditoria::create([
            'usuario_id' => Auth::id(),
            'acao' => "Turmas: Editou turma",
            'tabela_afetada' => 'turmas',
            'registro_id' => $turma->id,
            'detalhes' => "Dados da turma {$turma->nome} atualizados.",
            'data_hora' => now()
        ]);

        return redirect()->route('turmas.index')->with('success', 'Turma atualizada com sucesso!');
    }

    /**
     * Remove uma turma.
     */
    public function destroy($id)
    {
        $turma = Turma::findOrFail($id);
        $nome = $turma->nome;
        
        if ($turma->criancas()->exists() || Matricula::where('turma_id', $turma->id)->exists()) {
            return redirect()->back()->with('error', 'Não é possível excluir uma turma que possui crianças ou histórico de matrículas.');
        }

        $turma->delete();

        LogAuditoria::create([
            'usuario_id' => Auth::id(),
            'acao' => "Turmas: Excluiu turma",
            'tabela_afetada' => 'turmas',
            'registro_id' => $id,
            'detalhes' => "Turma {$nome} removida do sistema.",
            'data_hora' => now()
        ]);

        return redirect()->route('turmas.index')->with('success', 'Turma excluída com sucesso!');
    }
}
