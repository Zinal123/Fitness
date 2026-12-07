{{--
    A single-series column chart, drawn as SVG on the server. Columns start at zero.
    bars: list of ['label' => 'text for tooltip/table', 'axis' => 'short x-axis text', 'value' => number, 'text' => 'tooltip value', 'short' => 'label for the tallest bar']
    emphasis: when true only the tallest column is blue and the rest are gray (use when one column is the point)
--}}
@props(['bars', 'title' => 'Chart', 'emphasis' => false, 'columnHeader' => 'Value', 'width' => 640])

@php
    $items = collect($bars)->values();
    $n = $items->count();
    $W = (int) $width; $H = 240; $ml = 46; $mr = 12; $mt = 22; $mb = 28;
    $pw = $W - $ml - $mr; $ph = $H - $mt - $mb;
    $baseY = $mt + $ph;

    $maxValue = (float) ($items->max('value') ?? 0);
    $axis = \App\Support\Chart::axis(0, $maxValue, true);
    $Y = fn ($v) => $baseY - ($v / $axis['max']) * $ph;

    $slot = $pw / max(1, $n);
    $thickness = min(24, max(3, $slot * 0.62));
    $maxIndex = $maxValue > 0 ? $items->search(fn ($b) => (float) $b['value'] === $maxValue) : null;

    // Skip x labels when columns are packed tight so they never collide.
    $every = max(1, (int) ceil($n / 8));
@endphp

<figure x-data="{ i: null }" class="m-0">
    <div class="relative" @mouseleave="i = null">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img" aria-label="{{ $title }}" font-family="system-ui, -apple-system, 'Segoe UI', sans-serif">
            @foreach ($axis['ticks'] as $tick)
                <line x1="{{ $ml }}" x2="{{ $W - $mr }}" y1="{{ round($Y($tick), 1) }}" y2="{{ round($Y($tick), 1) }}" stroke="{{ $tick == 0 ? '#c3c2b7' : '#e1e0d9' }}" stroke-width="1"/>
                <text x="{{ $ml - 8 }}" y="{{ round($Y($tick), 1) + 4 }}" text-anchor="end" font-size="11" fill="#898781">{{ \App\Support\Chart::compact($tick) }}</text>
            @endforeach

            @foreach ($items as $k => $b)
                @php
                    $cx = $ml + $slot * $k + $slot / 2;
                    $h = ((float) $b['value'] / $axis['max']) * $ph;
                    $fill = (! $emphasis || $k === $maxIndex) ? '#2a78d6' : '#c3c2b7';
                @endphp
                @if ($h > 0)
                    <path d="{{ \App\Support\Chart::columnPath($cx - $thickness / 2, $thickness, $h, $baseY) }}" fill="{{ $fill }}" :opacity="i === null || i === {{ $k }} ? 1 : 0.55"/>
                @endif
                @if ($k % $every === 0)
                    <text x="{{ round($cx, 1) }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="11" fill="#898781">{{ $b['axis'] ?? $b['label'] }}</text>
                @endif
                {{-- the hit zone is the whole slot, taller than the column --}}
                <rect x="{{ round($ml + $slot * $k, 1) }}" y="{{ $mt }}" width="{{ round($slot, 1) }}" height="{{ $ph }}" fill="transparent" tabindex="0"
                      aria-label="{{ $b['label'] }}: {{ $b['text'] }}"
                      @mouseenter="i = {{ $k }}" @focus="i = {{ $k }}" @blur="i = null"/>
            @endforeach

            {{-- one direct label: the tallest column --}}
            @if ($maxIndex !== null && $maxValue > 0)
                <text x="{{ round($ml + $slot * $maxIndex + $slot / 2, 1) }}" y="{{ round($Y($maxValue) - 6, 1) }}" text-anchor="middle" font-size="12" font-weight="600" fill="#0b0b0b">{{ $items[$maxIndex]['short'] ?? $items[$maxIndex]['text'] }}</text>
            @endif
        </svg>

        @foreach ($items as $k => $b)
            <div x-show="i === {{ $k }}" x-cloak class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-md border border-gray-200 bg-white px-3 py-2 text-xs shadow-sm"
                 style="left: {{ round(min(86, max(14, ($ml + $slot * $k + $slot / 2) / $W * 100)), 1) }}%">
                <p class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="inline-block h-0.5 w-3 rounded bg-[#2a78d6]"></span>{{ $b['text'] }}</p>
                <p class="mt-0.5 text-gray-600">{{ $b['label'] }}</p>
            </div>
        @endforeach
    </div>

    <details class="mt-3 text-sm">
        <summary class="cursor-pointer text-gray-500 hover:text-gray-700">View as table</summary>
        <div class="mt-2 max-h-64 overflow-y-auto">
            <table class="w-full max-w-sm text-left">
                <thead class="text-xs uppercase tracking-wide text-gray-500"><tr><th class="py-1 pe-4"></th><th class="py-1">{{ $columnHeader }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($items as $b)
                        <tr><td class="py-1 pe-4 text-gray-600">{{ $b['label'] }}</td><td class="py-1 tabular-nums text-gray-900">{{ $b['text'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</figure>
