<x-app-layout>
    <div class="max-w-7xl mx-auto p-6 bg-white rounded-lg my-8 space-y-6">
        <h2 class="text-2xl font-bold text-multirao-roxo">Revisar importação</h2>
        <p>{{ $revisao['arquivo'] }} — {{ $revisao['data']['child']['nome'] ?? 'Criança sem nome' }}.</p>
        <p>Ano letivo: {{ \App\Models\AnoLetivo::find($revisao['ano_letivo_id'])?->ano }}. Período na ONG: {{ $revisao['periodo'] === 'Manha' ? 'Manhã' : 'Tarde' }}.</p>
        <p>Nenhum cadastro é gravado antes da confirmação. Esta revisão expira em 24 horas após o envio. Datas corrigidas devem usar dd/mm/aaaa ou aaaa-mm-dd.</p>
        @if ($errors->any())
            <div role="alert" class="bg-red-100 p-4"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if (isset($revisao['confirmada_id']))
            <p>Esta revisão já foi confirmada.</p>
            <a class="underline" href="{{ route('matricula.historico', $revisao['confirmada_id']) }}">Consultar cadastro</a>
        @else
        <form method="POST" action="{{ route('importacao.criancas.confirmar', $token) }}" class="space-y-6">
            @csrf
            @forelse ($revisao['data']['issues'] as $id => $issue)
                <fieldset class="border rounded p-4 space-y-3">
                    <legend class="font-bold">{{ \App\Services\Importacao\CamposRevisao::rotulo($issue['campo']) }}{{ $issue['obrigatorio'] ? ' (obrigatório)' : '' }}</legend>
                    <p>Origem: {{ $issue['origem'] }}</p>
                    <p>Original: {{ is_bool($issue['original']) ? ($issue['original'] ? 'Sim' : 'Não') : $issue['original'] }}</p>
                    <p>Sugestão: {{ $issue['sugestao'] === null ? 'Sem sugestão segura' : (is_bool($issue['sugestao']) ? ($issue['sugestao'] ? 'Sim' : 'Não') : $issue['sugestao']) }}</p>
                    <p>{{ $issue['motivo'] }}</p>
                    <label class="block">Decisão
                        <select name="decisoes[{{ $id }}][acao]" required class="w-full rounded border-gray-300">
                            <option value="">Selecione...</option>
                            @if ($issue['sugestao'] !== null)<option value="aceitar" @selected(old("decisoes.$id.acao") === 'aceitar')>Confirmar sugestão</option>@endif
                            <option value="corrigir" @selected(old("decisoes.$id.acao") === 'corrigir')>Informar outro valor</option>
                            @if (! $issue['obrigatorio'] && $issue['tipo'] !== 'omission')<option value="pendente" @selected(old("decisoes.$id.acao") === 'pendente')>Deixar pendente</option>@endif
                        </select>
                    </label>
                    <label class="block">Valor para correção
                        @if ($issue['opcoes'] || $issue['tipo'] === 'boolean')
                        <select name="decisoes[{{ $id }}][valor]" class="w-full rounded border-gray-300">
                            <option value="">Selecione...</option>
                            @foreach ($issue['tipo'] === 'boolean' ? [1 => 'Sim', 0 => 'Não'] : array_combine($issue['opcoes'], $issue['opcoes']) as $value => $label)
                            <option value="{{ $value }}" @selected((string) old("decisoes.$id.valor") === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @else
                        <input name="decisoes[{{ $id }}][valor]" value="{{ old("decisoes.$id.valor") }}" class="w-full rounded border-gray-300" maxlength="255">
                        @endif
                    </label>
                </fieldset>
            @empty
                <p>Nenhuma ambiguidade reconhecida. Confira os dados lidos antes de confirmar.</p>
            @endforelse
            <details class="border rounded p-4">
                <summary class="cursor-pointer font-bold">Conferir todos os dados lidos</summary>
                <dl class="mt-4 space-y-2">
                    @foreach (\Illuminate\Support\Arr::dot(\Illuminate\Support\Arr::only($revisao['data'], ['child', 'guardian', 'parents', 'housing', 'family', 'contacts', 'answers'])) as $field => $value)
                        <div><dt class="font-bold">{{ \App\Services\Importacao\CamposRevisao::rotulo($field) }}</dt><dd class="break-words">{{ is_bool($value) ? ($value ? 'Sim' : 'Não') : (is_array($value) ? 'Sem respostas' : ($value ?? 'Não informado')) }}</dd></div>
                    @endforeach
                </dl>
            </details>
            <details class="border rounded p-4"><summary class="cursor-pointer font-bold">Informações ausentes e observações da leitura</summary>
                @foreach ($revisao['data']['originals'] as $source)
                    @if (!empty($source['observacao']))<p class="my-2">{{ $source['origem'] }} — Observação: {{ $source['observacao'] }}</p>@endif
                @endforeach
                <ul class="mt-4 space-y-1">@foreach ($revisao['data']['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
            </details>
            <label class="block"><input type="checkbox" name="anamnese_pendente" value="1" @checked(old('anamnese_pendente'))> Confirmo a importação como anamnese pendente caso não haja respostas. A criança ficará aprovada, aguardando anamnese.</label>
            <button type="submit" class="bg-multirao-roxo text-white rounded px-6 py-3 font-bold">Confirmar e gravar cadastro</button>
        </form>
        <form method="POST" action="{{ route('importacao.criancas.cancelar', $token) }}">
            @csrf @method('DELETE')
            <button type="submit" class="underline text-red-700">Cancelar revisão</button>
        </form>
        @endif
    </div>
</x-app-layout>
