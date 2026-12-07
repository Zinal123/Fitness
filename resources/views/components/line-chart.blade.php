{{--
    A single-series line chart over time, drawn as SVG on the server.
    points: list of ['x' => unix timestamp, 'y' => number, 'label' => 'text for the axis/table', 'value' => 'text for the tooltip']
    target: optional reference value drawn as a thin line with a label
--}}
@props(['points', 'title' => 'Chart', 'unit' => '', 'target' => null, 'targetLabel' => 'Target'])

@php
    $pts = collect($points)->values();
    $W = 640; $H = 260; $ml = 46; $mr = 26; $mt = 16; $mb = 30;
    $pw = $W - $ml - $mr; $ph = $H - $mt - $mb;
    $baseY = $mt + $ph;

    $values = $pts->pluck('y')->map(fn ($v) => (float) $v)->all();

    // A target far from the data would squash the real trend flat, so it is only drawn when it sits near the data.
    if ($target !== null) {
        $withTarget = array_merge($values, [(float) $target]);
        $dataSpan = max($values) - min($values);

        if ((max($withTarget) - min($withTarget)) > max(3 * $dataSpan, 5)) {
            $target = null;
        }
    }

    $range = $target !== null ? array_merge($values, [(float) $target]) : $values;
    $axis = \App\Support\Chart::axis(min($range), max($range), false);
    $span = max(1e-9, $axis['max'] - $axis['min']);

    $t0 = $pts->first()['x'];
    $tspan = max(1, $pts->last()['x'] - $t0);
    $X = fn ($t) => $pts->count() === 1 ? $ml + $pw / 2 : $ml + ($t - $t0) / $tspan * $pw;
    $Y = fn ($v) => $mt + (1 - ($v - $axis['min']) / $span) * $ph;

    $xs = $pts->map(fn ($p) => round($X($p['x']), 1))->all();
    $ys = $pts->map(fn ($p) => round($Y($p['y']), 1))->all();
    $line = collect($xs)->map(fn ($x, $i) => $x.','.$ys[$i])->implode(' ');
    $area = 'M'.$xs[0].','.$baseY.' L'.collect($xs)->map(fn ($x, $i) => $x.','.$ys[$i])->implode(' L').' L'.end($xs).','.$baseY.' Z';
    $last = $pts->count() - 1;

    // About five date labels along the bottom, evenly spaced in time.
    $xTicks = $pts->count() === 1 ? [$pts->first()] : collect(range(0, 4))->map(fn ($i) => ['x' => $t0 + $tspan * $i / 4])->all();
    $fmtDate = fn ($t) => \Illuminate\Support\Carbon::createFromTimestamp($t, config('app.timezone'))->format($tspan > 86400 * 300 ? 'M Y' : 'd M');
@endphp

<figure x-data="{ i: null }" class="m-0">
    <div class="relative" @mouseleave="i = null">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img" aria-label="{{ $title }}" font-family="system-ui, -apple-system, 'Segoe UI', sans-serif">
            {{-- grid: hairline, solid, one step off the surface --}}
            @foreach ($axis['ticks'] as $tick)
                <line x1="{{ $ml }}" x2="{{ $W - $mr }}" y1="{{ round($Y($tick), 1) }}" y2="{{ round($Y($tick), 1) }}" stroke="#e1e0d9" stroke-width="1"/>
                <text x="{{ $ml - 8 }}" y="{{ round($Y($tick), 1) + 4 }}" text-anchor="end" font-size="11" fill="#898781">{{ \App\Support\Chart::tick($tick, $axis['step']) }}</text>
            @endforeach

            @foreach ($xTicks as $k => $tick)
                <text x="{{ round($X($tick['x']), 1) }}" y="{{ $H - 8 }}" text-anchor="{{ $pts->count() === 1 ? 'middle' : ($k === 0 ? 'start' : ($k === count($xTicks) - 1 ? 'end' : 'middle')) }}" font-size="11" fill="#898781">{{ $fmtDate($tick['x']) }}</text>
            @endforeach

            @if ($target !== null)
                <line x1="{{ $ml }}" x2="{{ $W - $mr }}" y1="{{ round($Y($target), 1) }}" y2="{{ round($Y($target), 1) }}" stroke="#52514e" stroke-width="1"/>
                <text x="{{ $W - $mr }}" y="{{ round($Y($target), 1) - 5 }}" text-anchor="end" font-size="11" fill="#52514e">{{ $targetLabel }}</text>
            @endif

            @if ($pts->count() > 1)
                <path d="{{ $area }}" fill="#2a78d6" fill-opacity="0.10"/>
                <polyline points="{{ $line }}" fill="none" stroke="#2a78d6" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
            @endif

            {{-- current value: end dot with a 2px surface ring, and its value as the one direct label --}}
            <circle cx="{{ $xs[$last] }}" cy="{{ $ys[$last] }}" r="5" fill="#2a78d6" stroke="#fcfcfb" stroke-width="2"/>
            <text x="{{ $xs[$last] }}" y="{{ $ys[$last] - 12 }}" text-anchor="{{ $xs[$last] > $W - 70 ? 'end' : 'middle' }}" font-size="12" font-weight="600" fill="#0b0b0b">{{ $pts[$last]['value'] }}</text>

            {{-- hover layer: crosshair + highlighted dot, with hit zones wider than the dots --}}
            @foreach ($pts as $k => $p)
                @php
                    $from = $k === 0 ? $ml : ($xs[$k - 1] + $xs[$k]) / 2;
                    $to = $k === $last ? $W - $mr : ($xs[$k] + $xs[$k + 1]) / 2;
                @endphp
                <g x-show="i === {{ $k }}" x-cloak>
                    <line x1="{{ $xs[$k] }}" x2="{{ $xs[$k] }}" y1="{{ $mt }}" y2="{{ $baseY }}" stroke="#898781" stroke-width="1"/>
                    <circle cx="{{ $xs[$k] }}" cy="{{ $ys[$k] }}" r="5" fill="#2a78d6" stroke="#fcfcfb" stroke-width="2"/>
                </g>
                <rect x="{{ round($from, 1) }}" y="{{ $mt }}" width="{{ round(max(24, $to - $from), 1) }}" height="{{ $ph }}" fill="transparent" tabindex="0"
                      aria-label="{{ $p['label'] }}: {{ $p['value'] }}"
                      @mouseenter="i = {{ $k }}" @focus="i = {{ $k }}" @blur="i = null"/>
            @endforeach
        </svg>

        @foreach ($pts as $k => $p)
            <div x-show="i === {{ $k }}" x-cloak class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-md border border-gray-200 bg-white px-3 py-2 text-xs shadow-sm"
                 style="left: {{ round(min(86, max(14, $xs[$k] / $W * 100)), 1) }}%">
                <p class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="inline-block h-0.5 w-3 rounded bg-[#2a78d6]"></span>{{ $p['value'] }}</p>
                <p class="mt-0.5 text-gray-600">{{ $p['label'] }}</p>
            </div>
        @endforeach
    </div>

    <details class="mt-3 text-sm">
        <summary class="cursor-pointer text-gray-500 hover:text-gray-700">View as table</summary>
        <table class="mt-2 w-full max-w-sm text-left">
            <thead class="text-xs uppercase tracking-wide text-gray-500"><tr><th class="py-1 pe-4">Date</th><th class="py-1">{{ $title }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($pts->reverse() as $p)
                    <tr><td class="py-1 pe-4 text-gray-600">{{ $p['label'] }}</td><td class="py-1 tabular-nums text-gray-900">{{ $p['value'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>
</figure>
