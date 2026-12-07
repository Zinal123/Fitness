@props(['status'])

@php
    [$color, $label] = match ($status) {
        'pending' => ['bg-amber-100 text-amber-800', 'Waiting'],
        'rejected' => ['bg-red-100 text-red-700', 'Rejected'],
        default => ['bg-green-100 text-green-700', 'Approved'],
    };
@endphp

<span {{ $attributes->merge(['class' => "rounded-full px-2 py-0.5 text-xs font-medium {$color}"]) }}>{{ $label }}</span>
