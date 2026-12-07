@php
    $color = match ($broadcast->status) {
        'sent' => 'bg-green-100 text-green-700',
        'scheduled' => 'bg-sky-100 text-sky-700',
        'sending' => 'bg-amber-100 text-amber-800',
        'failed' => 'bg-red-100 text-red-700',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp
<span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $color }}">{{ $broadcast->status_label }}</span>
