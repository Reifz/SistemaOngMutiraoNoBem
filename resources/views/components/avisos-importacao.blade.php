@props(['avisos' => []])
@php($grupos = \App\Services\Importacao\ApresentadorAvisos::agrupar($avisos))
<ul class="space-y-3 text-sm text-gray-700">
    @foreach($grupos as $grupo => $campos)
        <li>
            <span class="font-bold">{{ $grupo }}:</span>
            {{ implode('; ', $campos) }}.
        </li>
    @endforeach
</ul>
