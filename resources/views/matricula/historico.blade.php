<x-app-layout>
    <div class="max-w-8xl mx-auto sm:px-6 lg:px-8 py-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-t-8 border-multirao-roxo">
            <div class="p-8 text-gray-900">
                
                <div class="flex justify-between items-center mb-8 pb-4 border-b page-heading">
                    <div>
                        <h2 class="text-2xl font-bold text-multirao-roxo uppercase">Histórico Prontuário</h2>
                        <p class="text-gray-500 text-sm italic uppercase font-bold tracking-widest">Linha do tempo e registros de <b>{{ $crianca->nome }}</b></p>
                    </div>
                    <a href="javascript:history.back()" class="text-sm font-bold text-gray-400 hover:text-multirao-roxo transition flex items-center uppercase tracking-widest">
                        &larr; Voltar
                    </a>
                </div>

                <!-- Botões de Atalho para as Etapas -->
                <div class="grid gap-4 mb-10 form-grid">
                    <a href="{{ route('triagem.onlyRead', $crianca->id) }}" class="flex items-center justify-center p-4 bg-gray-50 border-2 border-dashed border-multirao-roxo/20 rounded-xl hover:bg-multirao-roxo hover:text-white transition group">
                        <div class="text-center">
                            <p class="text-[10px] font-black uppercase tracking-widest opacity-60 group-hover:text-white">Pré-Inscrição</p>
                            <p class="font-bold uppercase text-xs">Ver Pré-Inscrição</p>
                        </div>
                    </a>

                    @foreach($crianca->matriculas as $mat)
                        @php
                            $ano = $mat->anoLetivo->ano ?? '';
                            $anamneseDesteAno = $crianca->anamneses->where('ano_letivo_id', $mat->ano_letivo_id)->first();
                        @endphp
                        
                        <a href="{{ route('matricula.show', [$crianca->id, 'ano_letivo_id' => $mat->ano_letivo_id]) }}" class="flex items-center justify-center p-4 bg-gray-50 border-2 border-dashed border-multirao-roxo/20 rounded-xl hover:bg-multirao-roxo hover:text-white transition group">
                            <div class="text-center">
                                <p class="text-[10px] font-black uppercase tracking-widest opacity-60 group-hover:text-white">Ano {{ $ano }}</p>
                                <p class="font-bold uppercase text-xs">Matrícula {{ $ano }}</p>
                            </div>
                        </a>

                        @if($anamneseDesteAno)
                            <a href="{{ route('anamnese.show', [$crianca->id, 'ano_letivo_id' => $mat->ano_letivo_id]) }}" class="flex items-center justify-center p-4 bg-gray-50 border-2 border-dashed border-multirao-roxo/20 rounded-xl hover:bg-multirao-roxo hover:text-white transition group">
                                <div class="text-center">
                                    <p class="text-[10px] font-black uppercase tracking-widest opacity-60 group-hover:text-white">Ano {{ $ano }}</p>
                                    <p class="font-bold uppercase text-xs">Anamnese {{ $ano }}</p>
                                </div>
                            </a>
                        @endif
                    @endforeach
                </div>

                <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 mb-8">
                    <form action="{{ route('matricula.historico', $crianca->id) }}" method="GET" class="grid gap-4 items-end form-grid">
                        <div>
                            <label for="data_inicio" class="block text-xs font-bold text-multirao-roxo uppercase tracking-wider mb-1">Início</label>
                            <input type="date" name="data_inicio" id="data_inicio" value="{{ $data_inicio }}" class="w-full rounded-md border-gray-300 shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo text-sm">
                        </div>
                        <div>
                            <label for="data_fim" class="block text-xs font-bold text-multirao-roxo uppercase tracking-wider mb-1">Fim</label>
                            <input type="date" name="data_fim" id="data_fim" value="{{ $data_fim }}" class="w-full rounded-md border-gray-300 shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo text-sm">
                        </div>
                        <button type="submit" class="bg-multirao-roxo text-white font-bold py-2 px-4 rounded-md shadow hover:bg-opacity-90 transition uppercase text-xs">
                            Filtrar Histórico
                        </button>
                        <a href="{{ route('matricula.historico', $crianca->id) }}" class="bg-white text-gray-500 font-bold py-2 px-4 rounded-md shadow-sm border hover:bg-gray-100 transition uppercase text-xs text-center">
                            Limpar
                        </a>
                    </form>
                </div>

                @if(auth()->user()->ativo && auth()->user()->isAdmin() && $crianca->dados_importacao)
                    @include('importacao.relatorio', ['relatorio' => $crianca->dados_importacao])
                @endif

                <!-- Linha do Tempo (Logs) -->
                <div class="relative">
                    <div class="absolute left-4 top-0 bottom-0 w-0.5 bg-multirao-roxo/10"></div>
                    
                    <div class="space-y-8">
                        @forelse($logsAuditoria as $log)
                            <div class="relative pl-12">
                                <div class="absolute left-2.5 top-1.5 w-3.5 h-3.5 rounded-full bg-multirao-roxo border-4 border-white shadow-sm"></div>
                                <div class="bg-gray-50 p-6 rounded-xl border border-gray-100 shadow-sm hover:shadow-md transition">
                                    <div class="flex justify-between items-start mb-2 page-heading">
                                        <span class="text-[10px] font-black text-multirao-roxo uppercase tracking-widest bg-multirao-roxo/5 px-2 py-1 rounded">
                                            {{ $log->data_hora->format('d/m/Y H:i') }}
                                        </span>
                                        <span class="text-sm font-bold text-gray-400 uppercase">
                                            Por: {{ $log->usuario->name ?? 'Sistema' }}
                                        </span>
                                    </div>
                                    <h4 class="text-md font-black text-gray-800 uppercase mb-2">{{ $log->acao }}</h4>
                                    <x-detalhes-log :log="$log" />
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-20 bg-gray-50 rounded-xl border border-dashed border-gray-200">
                                <p class="text-gray-400 italic">Nenhum registro de atividade encontrado para esta criança.</p>
                            </div>
                        @endforelse
                    </div>
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
