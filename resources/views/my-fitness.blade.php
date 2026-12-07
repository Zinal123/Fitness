@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $status = $profile->cycleStatus();
    $tracking = (bool) old('tracks_cycle', $profile->tracks_cycle);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My fitness profile</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="rounded-lg bg-indigo-50 p-4 text-sm text-indigo-900">
            Your trainer uses this to choose exercises that suit your goal and body. Keep it up to date, especially if you get injured.
        </p>

        <form method="POST" action="{{ route('my-fitness.update') }}" class="space-y-6">
            @csrf @method('PUT')

            <section class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">About you</h2>
                @include('partials.fitness-fields')
            </section>

            {{-- Cycle tracking: optional, opt-in, private --}}
            @if ($cycleAvailable)
                <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm" x-data="{ on: @js($tracking), irregular: @js((bool) old('cycle_irregular', $profile->cycle_irregular)) }">
                    <div>
                        <h2 class="font-semibold text-gray-800">Cycle-aware training <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-600">Optional</span></h2>
                        <p class="mt-1 text-sm text-gray-600">
                            If you like, share where you are in your menstrual cycle so your trainer can plan how hard to push on different days.
                            It is your choice: this information is visible only to you and to trainers who are allowed to see it, and it is deleted if you switch this off.
                        </p>
                    </div>

                    <input type="hidden" name="tracks_cycle" value="0">
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-800">
                        <input type="checkbox" name="tracks_cycle" value="1" x-model="on" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Use my cycle to adjust my training suggestions
                    </label>

                    <div x-show="on" x-cloak class="space-y-4">
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label for="last_period_start" value="First day of last period" />
                                <input id="last_period_start" name="last_period_start" type="date" max="{{ now()->toDateString() }}"
                                       value="{{ old('last_period_start', $profile->last_period_start?->toDateString()) }}" class="{{ $input }}">
                                <x-input-error :messages="$errors->get('last_period_start')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="cycle_length_days" value="Usual cycle length (days)" />
                                <input id="cycle_length_days" name="cycle_length_days" type="number" min="21" max="45" value="{{ old('cycle_length_days', $profile->cycle_length_days) }}" class="{{ $input }}">
                                <x-input-error :messages="$errors->get('cycle_length_days')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="period_length_days" value="Period length (days)" />
                                <input id="period_length_days" name="period_length_days" type="number" min="2" max="10" value="{{ old('period_length_days', $profile->period_length_days) }}" class="{{ $input }}">
                                <x-input-error :messages="$errors->get('period_length_days')" class="mt-2" />
                            </div>
                        </div>

                        <input type="hidden" name="cycle_irregular" value="0">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="cycle_irregular" value="1" x-model="irregular" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            My cycle is irregular (we won't estimate phases, but your trainer will know to keep things flexible)
                        </label>
                    </div>
                </section>
            @endif

            <div class="flex items-center gap-3">
                <x-primary-button>Save my profile</x-primary-button>
            </div>
        </form>

        {{-- Current phase (only when tracking is on and usable) --}}
        @if ($cycleAvailable && $profile->tracks_cycle)
            <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold text-gray-800">Where you are now</h2>
                    <form method="POST" action="{{ route('my-fitness.period-started') }}">
                        @csrf
                        <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">My period started today</button>
                    </form>
                </div>

                @if ($today)
                    <div class="rounded-lg p-4 {{ $today['phase']->color() }}">
                        <p class="font-semibold">{{ $today['phase']->label() }} · day {{ $today['day'] }}</p>
                        <p class="mt-1 text-sm">{{ $today['phase']->tip() }}</p>
                        <p class="mt-2 text-xs font-medium">Training focus: {{ $today['phase']->focus() }}</p>
                    </div>
                    <div>
                        <h3 class="mb-2 text-sm font-medium text-gray-700">Next 4 weeks (estimate)</h3>
                        <x-cycle-outlook :outlook="$outlook" />
                    </div>
                @else
                    <p class="rounded-md bg-gray-50 p-4 text-sm text-gray-700">
                        @switch($status)
                            @case('incomplete') Add the first day of your last period above to see your phase. @break
                            @case('irregular') Phases aren't estimated for irregular cycles. Tell your trainer how you feel each day and they will adjust. @break
                            @case('stale') Your last period date is a while ago. Tap "My period started today" or update the date to get accurate estimates. @break
                            @default Not enough information yet.
                        @endswitch
                    </p>
                @endif
            </section>
        @endif

        <p class="text-xs text-gray-500">
            This is general fitness guidance, not medical advice. Cycle phases are estimates and everyone responds differently. Stop and get medical advice if you feel pain, dizziness, or anything unusual, or if you are pregnant or have a health condition.
        </p>
    </div>
</x-app-layout>
