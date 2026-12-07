@php
    $days = \App\Models\ScheduledExercise::DAYS;
    $isToday = $selected === $today;
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $trainerMeals = $trainerDays->get($selected, collect());
    $ownMeals = $ownDays->get($selected, collect());
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My diet</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        {{-- Day tabs --}}
        <nav class="grid grid-cols-7 gap-1 sm:gap-2" aria-label="Days of the week">
            @foreach ($days as $number => $name)
                @php($count = $trainerDays->get($number, collect())->count() + $ownDays->get($number, collect())->count())
                <a href="{{ route('my-diet', ['day' => $number]) }}"
                   @if ($number === $selected) aria-current="page" @endif
                   class="flex flex-col items-center rounded-lg border px-1 py-2 text-center transition sm:px-3
                          {{ $number === $selected ? 'border-indigo-600 bg-indigo-600 text-white shadow' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' }}">
                    <span class="text-xs font-semibold sm:text-sm">{{ substr($name, 0, 3) }}</span>
                    <span class="mt-0.5 text-[10px] sm:text-xs {{ $number === $selected ? 'text-indigo-100' : 'text-gray-500' }}">{{ $count === 0 ? '–' : $count.' meals' }}</span>
                </a>
            @endforeach
        </nav>

        @if ($trainerPlan)
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-800">{{ $trainerPlan->name }} <span class="text-sm font-normal text-gray-500">from your trainer &middot; {{ $days[$selected] }}</span></h2>
                @if ($trainerPlan->daily_calories)
                    <p class="mt-1 text-xs text-gray-500">Target: {{ $trainerPlan->daily_calories }} kcal a day.</p>
                @endif
                @if ($trainerPlan->notes)
                    <p class="mt-2 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-700">{{ $trainerPlan->notes }}</p>
                @endif
                @include('partials.my-diet-meals', ['meals' => $trainerMeals, 'removable' => false])
            </section>
        @else
            <div class="rounded-lg bg-white p-6 text-center text-sm text-gray-500 shadow-sm">Your trainer has not given you a diet plan yet.</div>
        @endif

        <section class="rounded-lg bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-800">My own plan <span class="text-sm font-normal text-gray-500">&middot; {{ $days[$selected] }}</span></h2>
            @if ($ownMeals->isEmpty() && ! $canEdit)
                <p class="mt-2 text-sm text-gray-500">Nothing planned.</p>
            @endif
            @include('partials.my-diet-meals', ['meals' => $ownMeals, 'removable' => $canEdit])

            @if ($canEdit)
                <form method="POST" action="{{ route('my-diet.meals.store') }}" class="mt-5 space-y-4 border-t border-gray-100 pt-4">
                    @csrf
                    <h3 class="text-sm font-semibold text-gray-800">Add a meal to my plan</h3>
                    @include('partials.diet-meal-fields', ['input' => $input])
                    <x-primary-button>Add meal</x-primary-button>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
