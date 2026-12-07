{{-- A tiny trend line (no axes) for a stat tile. values: list of numbers, oldest first. The latest point is the accent. --}}
@props(['values', 'label' => 'Trend'])

@php
    $v = collect($values)->map(fn ($x) => (float) $x)->values();
    $W = 120; $H = 36; $pad = 5;
    $min = $v->min(); $max = $v->max();
    $span = max(1e-9, $max - $min);
    $n = $v->count();
    $xs = $v->map(fn ($y, $i) => $n === 1 ? $W / 2 : round($pad + $i / ($n - 1) * ($W - 2 * $pad), 1));
    $ys = $v->map(fn ($y) => $max === $min ? $H / 2 : round($pad + (1 - ($y - $min) / $span) * ($H - 2 * $pad), 1));
@endphp

<svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-9 w-[120px]" role="img" aria-label="{{ $label }}">
    @if ($n > 1)
        <polyline points="{{ $xs->map(fn ($x, $i) => $x.','.$ys[$i])->implode(' ') }}" fill="none" stroke="#c3c2b7" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
    @endif
    <circle cx="{{ $xs->last() }}" cy="{{ $ys->last() }}" r="4" fill="#2a78d6" stroke="#fcfcfb" stroke-width="2"/>
</svg>
