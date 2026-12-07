@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.diet.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Diet plan</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">Change a meal of {{ $customer->name }}</h1>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('admin.schedules.diet.meals.update', [$customer, $meal]) }}" class="mx-auto max-w-2xl space-y-4 rounded-lg bg-white p-6 shadow-sm">
        @csrf @method('PUT')
        @include('partials.diet-meal-fields', ['input' => $input, 'meal' => $meal])
        <x-primary-button>Save meal</x-primary-button>
    </form>
</x-app-layout>
