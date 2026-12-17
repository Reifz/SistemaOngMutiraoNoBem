<details class="border rounded p-4 mb-8">
    <summary class="font-bold cursor-pointer">Relatório da importação</summary>
    <p class="my-3">Arquivo: {{ $relatorio['arquivo'] }}. Confirmado em {{ $relatorio['data'] }} pelo administrador #{{ $relatorio['usuario_id'] }}.</p>
    <p>{{ $relatorio['anamnese_pendente'] ? 'Anamnese importada como pendente.' : 'Anamnese concluída na importação.' }}</p>
    <p>Este relatório preserva as decisões da importação e não é alterado por edições posteriores.</p>
    @if(!empty($relatorio['nascimento_provisorio']))
        <p class="bg-yellow-50 border rounded p-3 my-3">Nascimento provisório na importação: {{ $relatorio['nascimento_provisorio'] }}. A data atual de São Paulo foi usada porque o nascimento não estava disponível ou era inválido. Confira e corrija no cadastro.</p>
    @endif
    @if(!empty($relatorio['conflitos_documentos']))
        <div class="bg-yellow-50 border rounded p-3 my-3">
            <p class="font-bold">Documentos omitidos no momento da importação</p>
            <p>Este registro é histórico e não indica se o documento já foi corrigido no cadastro.</p>
            @foreach ($relatorio['conflitos_documentos'] as $campo => $conflito)
                <p>{{ strtoupper($campo) }} original: {{ $conflito['original'] }}. Campo importado vazio por coincidência com:
                    @foreach ($conflito['cadastros'] as $cadastro)
                        #{{ $cadastro['id'] }} — {{ $cadastro['nome'] }}{{ $loop->last ? '.' : ';' }}
                    @endforeach
                </p>
            @endforeach
        </div>
    @endif
    @foreach ($relatorio['decisoes'] as $decision)
        <div class="border rounded p-3 my-3 break-words">
            <p class="font-bold">{{ \App\Services\Importacao\CamposRevisao::rotulo($decision['campo']) }} — {{ $decision['origem'] }}</p>
            <p>Original: {{ $decision['original'] }}</p>
            <p>{{ $decision['motivo'] }}</p>
            <p>Decisão: {{ $decision['acao'] }}. Valor adotado: {{ is_bool($decision['adotado']) ? ($decision['adotado'] ? 'Sim' : 'Não') : ($decision['adotado'] ?? 'Pendente') }}.</p>
            <p>Administrador #{{ $decision['usuario_id'] }} — {{ $decision['data'] }}</p>
        </div>
    @endforeach
    <details class="my-4"><summary class="cursor-pointer">Valores originais e observações</summary>
        @foreach ($relatorio['originais'] as $field => $source)
            <p class="my-2 break-words"><b>{{ $field }}</b> — {{ $source['origem'] }}: {{ $source['original'] }}
                @if(!empty($source['observacao']))<br>Observação: {{ $source['observacao'] }}@endif
            </p>
        @endforeach
    </details>
    <details class="my-4"><summary class="cursor-pointer">Dados adotados na importação</summary>
        @foreach (\Illuminate\Support\Arr::dot($relatorio['adotados']) as $field => $value)
            <p class="my-2 break-words"><b>{{ $field }}</b>: {{ is_bool($value) ? ($value ? 'Sim' : 'Não') : (is_array($value) ? 'Sem respostas' : ($value ?? 'Não informado')) }}</p>
        @endforeach
    </details>
    <ul class="my-4">@foreach ($relatorio['avisos'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
</details>
