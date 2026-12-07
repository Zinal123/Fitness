{{-- Shared by the customer's own progress page and the read-only page trainers open for a client.
     Expects what App\Services\ProgressReport::for() returns; $mine = false when a trainer is looking. --}}
@php
    $mine = $mine ?? true;
    $fmt = fn ($f, $v) => \App\Services\ProgressReport::format($f, $v);
    $label = $fields[$metric]['label'];
@endphp

<div class="grid gap-4 sm:grid-cols-3">
    <div class="rounded-lg bg-white p-5 shadow-sm">
        <p class="text-sm text-gray-500">Latest {{ strtolower($label) }}</p>
        <p class="mt-1 text-3xl font-bold text-gray-900">{{ $latest !== null ? $fmt($metric, $latest) : '—' }}</p>
        @if ($latestOn)<p class="text-xs text-gray-500">{{ $latestOn->format('d M Y') }}</p>@endif
    </div>
    <div class="rounded-lg bg-white p-5 shadow-sm">
        <p class="text-sm text-gray-500">Change since {{ $firstOn ? $firstOn->format('d M Y') : ($mine ? 'your first entry' : 'the first entry') }}</p>
        @if ($change !== null)
            <p class="mt-1 text-3xl font-bold text-gray-900">
                <span aria-hidden="true" class="text-xl">{{ $change > 0 ? '▲' : ($change < 0 ? '▼' : '■') }}</span>
                {{ $change > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($change, 1), '0'), '.') }} {{ $fields[$metric]['unit'] === '%' ? 'points' : $fields[$metric]['unit'] }}
            </p>
        @else
            <p class="mt-1 text-3xl font-bold text-gray-500">—</p>
            <p class="text-xs text-gray-500">{{ $mine ? 'Log at least two entries to see a change.' : 'At least two entries are needed to show a change.' }}</p>
        @endif
    </div>
    <div class="rounded-lg bg-white p-5 shadow-sm">
        <p class="text-sm text-gray-500">Entries logged</p>
        <p class="mt-1 text-3xl font-bold text-gray-900">{{ $entryCount }}</p>
        @if ($lastEntry)<p class="text-xs text-gray-500">last on {{ $lastEntry->measured_on->format('d M Y') }}</p>@endif
    </div>
</div>

<section class="rounded-lg bg-white p-5 shadow-sm">
    <h2 class="font-semibold text-gray-800">{{ $label }} over time <span class="text-sm font-normal text-gray-500">({{ $fields[$metric]['unit'] }})</span></h2>
    @if ($target !== null && $latest !== null)
        @php
            $away = abs($latest - (float) $target);
            $targetText = ($mine ? 'Your' : 'Their').' target is '.$fmt('weight_kg', (float) $target).($away >= 0.05
                ? ' · '.rtrim(rtrim(number_format($away, 1), '0'), '.').' kg '.($latest > (float) $target ? 'above' : 'below').' it right now.'
                : ' · '.($mine ? 'you are' : 'they are').' right on it.');
        @endphp
        <p class="mt-1 text-sm text-gray-600">{{ $targetText }}</p>
    @endif
    @if (count($points) > 0)
        <div class="mt-3">
            <x-line-chart :points="$points" :title="$label" :target="$target !== null ? (float) $target : null" :target-label="'Target '.$fmt('weight_kg', (float) $target)" />
        </div>
    @else
        <p class="py-10 text-center text-sm text-gray-500">No {{ strtolower($label) }} logged yet.{{ $mine ? ' Add your first entry below.' : '' }}</p>
    @endif
</section>
