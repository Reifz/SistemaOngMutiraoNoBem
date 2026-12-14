@props(['name', 'value' => null])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $selected = old($key, $value);
    $selected = is_bool($selected) ? (string) (int) $selected : (string) $selected;
@endphp
<select name="{{ $name }}" {{ $attributes->class(['w-full border-gray-300 rounded-md shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo']) }}>
    <option value="" @selected($selected === '')>Não informado</option>
    <option value="1" @selected($selected === '1')>Sim</option>
    <option value="0" @selected($selected === '0')>Não</option>
</select>
