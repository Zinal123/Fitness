@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Schedule</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">Diet plan of {{ $customer->name }}</h1>
        </div>
    </x-slot>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-1">
            @can('diet_plans.create')
                <form method="POST" action="{{ route('admin.schedules.diet.save', $customer) }}" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
                    @csrf @method('PUT')
                    <h2 class="font-semibold text-gray-800">{{ $plan ? 'The plan' : 'Start a plan' }}</h2>
                    <div>
                        <x-input-label for="name" value="Name" />
                        <input id="name" name="name" type="text" maxlength="80" required value="{{ old('name', $plan?->name ?? 'Diet plan') }}" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="daily_calories" value="Daily calorie target (optional)" />
                        <input id="daily_calories" name="daily_calories" type="number" min="500" max="10000" value="{{ old('daily_calories', $plan?->daily_calories) }}" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('daily_calories')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="notes" value="Notes for {{ $customer->name }} (optional)" />
                        <textarea id="notes" name="notes" rows="3" maxlength="1000" class="{{ $input }}">{{ old('notes', $plan?->notes) }}</textarea>
                        <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                    </div>
                    <x-primary-button>Save plan</x-primary-button>
                </form>

                <form method="POST" action="{{ route('admin.schedules.diet.meals.store', $customer) }}" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
                    @csrf
                    <h2 class="font-semibold text-gray-800">Add a meal</h2>
                    @include('partials.diet-meal-fields', ['input' => $input])
                    <x-primary-button>Add meal</x-primary-button>
                </form>
            @endcan
        </div>

        <div class="space-y-6 xl:col-span-2">
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-gray-800">{{ $plan?->name ?? 'No plan yet' }}</h2>
                    @if ($plan)
                        @can('diet_plans.delete')
                            <form method="POST" action="{{ route('admin.schedules.diet.destroy', $customer) }}" onsubmit="return confirm('Remove the whole diet plan? {{ addslashes($customer->name) }}\'s ticks on its meals go too. Their own plan is not touched.')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Remove the whole plan</button>
                            </form>
                        @endcan
                    @endif
                </div>
                @if ($plan)
                    <p class="mt-1 text-xs text-gray-500">
                        @if ($plan->daily_calories) Target {{ $plan->daily_calories }} kcal a day. @endif
                        Written by {{ $plan->author?->name ?? 'a former staff member' }}.
                    </p>
                    @if ($plan->notes)
                        <p class="mt-2 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-700">{{ $plan->notes }}</p>
                    @endif
                    <div class="mt-4">
                        @include('partials.diet-week', ['byDay' => $byDay, 'plan' => $plan, 'manage' => true])
                    </div>
                @else
                    <p class="mt-2 text-sm text-gray-500">{{ $customer->name }} has no diet plan from the gym yet. Start one on the left.</p>
                @endif
            </section>

            @if ($ownPlan)
                <section class="rounded-lg bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-gray-800">The plan {{ $customer->name }} made themselves</h2>
                    <p class="mt-1 text-xs text-gray-500">Read-only: you can see it, but only {{ $customer->name }} changes it.</p>
                    <div class="mt-4">
                        @include('partials.diet-week', ['byDay' => $ownByDay, 'plan' => $ownPlan])
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
