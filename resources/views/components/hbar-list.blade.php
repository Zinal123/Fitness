{{-- Horizontal bars for a few named categories, largest first. items: list of ['label' => text, 'value' => number, 'text' => value shown at the bar tip] --}}
@props(['items'])

@php
    $rows = collect($items)->values();
    $max = max(1, (float) $rows->max('value'));
@endphp

<ul class="space-y-3">
    @foreach ($rows as $row)
        <li>
            <div class="flex items-baseline justify-between gap-3 text-sm">
                <span class="truncate text-gray-700">{{ $row['label'] }}</span>
                <span class="shrink-0 font-medium tabular-nums text-gray-900">{{ $row['text'] }}</span>
            </div>
            {{-- 10px thick, grows from the left baseline, 4px rounded data-end --}}
            <div class="mt-1 h-2.5">
                <div class="h-full rounded-r bg-[#2a78d6]" style="width: {{ max(1, round($row['value'] / $max * 100, 1)) }}%"></div>
            </div>
        </li>
    @endforeach
</ul>
