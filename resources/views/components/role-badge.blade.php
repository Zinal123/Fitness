@props(['name'])

@php
    $color = match ($name) {
        'super-admin' => 'bg-purple-100 text-purple-700',
        'admin' => 'bg-indigo-100 text-indigo-700',
        'trainer' => 'bg-emerald-100 text-emerald-700',
        'customer' => 'bg-sky-100 text-sky-700',
        default => 'bg-amber-100 text-amber-700',
    };
@endphp

<span {{ $attributes->merge(['class' => "rounded-full px-2 py-0.5 text-xs font-medium {$color}"]) }}>{{ ucwords(str_replace('-', ' ', $name)) }}</span>
