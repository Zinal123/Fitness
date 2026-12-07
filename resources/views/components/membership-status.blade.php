@props(['status'])

@php
    $color = match ($status) {
        'active' => 'bg-green-100 text-green-700',
        'frozen' => 'bg-violet-100 text-violet-700',
        'upcoming' => 'bg-sky-100 text-sky-700',
        'expired' => 'bg-gray-100 text-gray-600',
        'cancelled' => 'bg-red-100 text-red-700',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp

<span {{ $attributes->merge(['class' => "rounded-full px-2 py-0.5 text-xs font-medium {$color}"]) }}>{{ ucfirst($status) }}</span>
