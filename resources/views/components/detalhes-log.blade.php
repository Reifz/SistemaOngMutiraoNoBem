@props(['log'])
@php
    $ehImportacao = str_starts_with($log->acao, 'Importação Excel:');
    $importacao = $ehImportacao ? json_decode($log->detalhes, true) : null;
@endphp
@if($ehImportacao)
    <p class="text-sm text-gray-700">
        Cadastro importado de uma ficha Excel @if(is_array($importacao) && isset($importacao['ano'])) para o ano letivo {{ $importacao['ano'] }}@endif.
        Matrícula e anamnese concluídas.
    </p>
    <details class="mt-3 text-sm">
        <summary class="cursor-pointer font-bold text-multirao-roxo">Ver detalhes da importação</summary>
        <div class="mt-3 space-y-3">
            @if(is_array($importacao))
                @if(!empty($importacao['periodo']))
                    <p><span class="font-bold">Período:</span> {{ $importacao['periodo'] === 'Manha' ? 'Manhã' : $importacao['periodo'] }}.</p>
                @endif
                @if(!empty($importacao['arquivo']))
                    <p class="break-words"><span class="font-bold">Ficha original:</span> {{ $importacao['arquivo'] }}.</p>
                @endif
                @if(!empty($importacao['avisos']) && is_array($importacao['avisos']))
                    <p class="font-bold">Informações para conferência</p>
                    <x-avisos-importacao :avisos="$importacao['avisos']" />
                @endif
            @endif
            <details class="border-t pt-3">
                <summary class="cursor-pointer text-gray-500">Detalhes técnicos da leitura</summary>
                <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap break-words text-xs text-gray-500">{{ $log->detalhes }}</pre>
            </details>
        </div>
    </details>
@else
    <p class="text-sm text-gray-700 italic">"{{ $log->detalhes }}"</p>
@endif
