<x-app-layout>
    <div class="max-w-8xl mx-auto sm:px-6 lg:px-8 py-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-t-4 border-multirao-roxo min-h-[calc(100vh-12rem)]">
            <div class="p-8 text-gray-900">
            <div class="flex justify-between items-center mb-8 pb-4 border-b page-heading">
                <h2 class="text-2xl font-bold text-multirao-roxo uppercase">Importar Crianças</h2>
            </div>
            @if ($errors->any())
                <div role="alert" class="bg-red-100 border-l-4 border-red-500 text-red-800 p-4 mb-6">
                    <p class="font-bold">Importação não realizada</p>
                    <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            @if ($result = session('importacao'))
                <div role="status" class="bg-green-100 border-l-4 border-green-500 text-green-800 p-4 mb-6">
                    <p class="font-bold">Cadastro importado com sucesso!</p>
                    <p>{{ $result['nome'] }}: matrícula registrada; {{ !empty($result['anamnese_pendente']) ? 'anamnese pendente. A criança aguardará o preenchimento da anamnese.' : 'anamnese concluída.' }}</p>
                    <a class="underline" href="{{ route('matricula.historico', $result['id']) }}">Ver cadastro e histórico</a>
                </div>
                @if(!empty($result['conflitos_documentos']))
                    <div role="alert" class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                        <p class="font-bold">Documentos precisam de conferência</p>
                        <p>{{ implode(' e ', array_map('strtoupper', array_keys($result['conflitos_documentos']))) }} da criança ficaram vazios por coincidirem com outro cadastro. Os valores originais estão no relatório da importação.</p>
                        <a class="underline" href="{{ route('matricula.edit', $result['id']) }}">Conferir e corrigir cadastro</a>
                    </div>
                @endif
                @if(!empty($result['avisos']))
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                        <p class="font-bold text-gray-800">Algumas informações precisam de conferência</p>
                        <p class="text-sm text-gray-700 mt-1">Os campos opcionais que estavam vazios podem ser completados no cadastro. A ficha original foi salva.</p>
                        <details class="mt-3">
                            <summary class="font-bold text-sm text-multirao-roxo cursor-pointer">Ver informações para conferir</summary>
                            <div class="mt-3"><x-avisos-importacao :avisos="$result['avisos']" /></div>
                            <details class="mt-4 border-t pt-3 text-sm">
                                <summary class="cursor-pointer text-gray-500">Detalhes técnicos da leitura</summary>
                                <ul class="mt-2 space-y-1 text-xs text-gray-500">@foreach ($result['avisos'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
                            </details>
                        </details>
                    </div>
                @endif
            @endif
            <form data-importacao-lote method="POST" action="{{ route('importacao.criancas.store') }}" enctype="multipart/form-data" class="space-y-6">
                @csrf
                <div class="grid grid-cols-1 gap-6">
                <div>
                    <label for="ano_letivo_id" class="block text-xs font-bold text-multirao-roxo uppercase mb-2">Ano letivo</label>
                    <select id="ano_letivo_id" name="ano_letivo_id" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo">
                        <option value="">Selecione...</option>
                        @foreach ($anos as $ano)<option value="{{ $ano->id }}" @selected(old('ano_letivo_id') == $ano->id)>{{ $ano->ano }}{{ $ano->status_ativo ? ' (ativo)' : '' }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="periodo" class="block text-xs font-bold text-multirao-roxo uppercase mb-2">Período na ONG</label>
                    <select id="periodo" name="periodo" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo">
                        <option value="">Selecione...</option>
                        <option value="Manha" @selected(old('periodo') === 'Manha')>Manhã</option>
                        <option value="Tarde" @selected(old('periodo') === 'Tarde')>Tarde</option>
                    </select>
                </div>
                </div>
                <div class="bg-gray-50 p-6 rounded-xl border border-gray-200">
                    <label for="arquivo" class="block text-xs font-bold text-multirao-roxo uppercase mb-2">Ficha da criança</label>
                    <input id="arquivo" type="file" name="arquivo" accept=".xlsx" multiple required aria-describedby="arquivo-ajuda" class="block w-full text-sm">
                    <p id="arquivo-ajuda" class="mt-2 text-sm text-gray-500">Selecione uma ou várias fichas Excel (.xlsx), de até 5 MB por arquivo. Todas usarão o mesmo ano letivo e período. Mantenha esta página aberta. O lote não será retomado após fechar ou recarregar a página.</p>
                </div>
                <div class="flex items-center justify-end mt-8 pt-6 border-t action-group">
                    <button class="bg-multirao-roxo text-white font-bold py-3 px-8 rounded-md shadow hover:bg-opacity-90 transition uppercase text-sm" type="submit">Importar fichas</button>
                </div>
            </form>
            </div>
        </div>
    </div>
</x-app-layout>
