@php $kind = $kind ?? 'text'; @endphp
@if($kind === 'currency' || $kind === 'number')
    {{ is_numeric($val ?? null) ? number_format((float) $val, 2) : ($val ?? '') }}
@elseif($kind === 'percent')
    {{ is_numeric($val ?? null) ? number_format((float) $val, 2).'%' : ($val ?? '') }}
@else
    {{ $val ?? '' }}
@endif
