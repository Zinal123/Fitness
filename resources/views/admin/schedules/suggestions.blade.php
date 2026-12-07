@php
    $days = \App\Models\ScheduledExercise::DAYS;
    $requestedPhase = request('phase');
    $tab = fn (bool $on) => 'rounded-full px-3 py-1 text-xs font-medium transition '.($on ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; {{ $customer->name }}</a>
            <h1 class="text-xl font-semibold text-gray-800">Suggested exercises</h1>
        </div>
    </x-slot>

    <div class="space-y-6">
        {{-- Who they are and what they need --}}
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h2 class="font-semibold text-gray-800">{{ $customer->name }}'s requirements</h2>
                @can('fitness_profiles.edit')
                    <a href="{{ route('admin.schedules.profile.edit', $customer) }}" class="text-sm font-medium text-indigo-600 hover:underline">{{ $profile ? 'Edit profile' : 'Create profile' }}</a>
                @endcan
            </div>

            @if (! $profile || ! $profile->isComplete())
                <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
                    The goal or experience level isn't set yet, so these suggestions are generic (beginner-friendly, nothing filtered by goal).
                </p>
            @endif

            @if ($profile)
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div><dt class="text-gray-500">Goal</dt><dd class="font-medium text-gray-900">{{ $profile->goal_label ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Experience</dt><dd class="font-medium text-gray-900">{{ $profile->experience_label ?? '—' }}</dd></div>
                    <div>
                        <dt class="text-gray-500">Body</dt>
                        <dd class="font-medium text-gray-900">
                            {{ $profile->height_cm ? $profile->height_cm.' cm' : '—' }} ·
                            {{ $profile->weight_kg ? (float) $profile->weight_kg.' kg' : '—' }}
                            @if ($profile->target_weight_kg) <span class="font-normal text-gray-500">→ {{ (float) $profile->target_weight_kg }} kg</span> @endif
                            @if ($profile->bmi) <span class="block text-xs font-normal text-gray-500">BMI {{ $profile->bmi }}</span> @endif
                        </dd>
                    </div>
                    <div><dt class="text-gray-500">Can train</dt><dd class="font-medium text-gray-900">{{ $profile->days_per_week ? $profile->days_per_week.' days / week' : '—' }}</dd></div>
                </dl>

                @if ($profile->limitation_labels)
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-gray-500">Plan around:</span>
                        @foreach ($profile->limitation_labels as $label)
                            <span class="rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">{{ $label }}</span>
                        @endforeach
                    </div>
                    @if (in_array('pregnancy', $profile->limitations ?? [], true) || in_array('heart_bp', $profile->limitations ?? [], true))
                        <p class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-800">
                            Hard exercises are hidden for this customer. Make sure they have medical clearance before training.
                        </p>
                    @endif
                @endif

                @if ($profile->notes)
                    <p class="mt-4 rounded-md bg-gray-50 p-3 text-sm text-gray-700"><span class="font-medium">Customer's note:</span> {{ $profile->notes }}</p>
                @endif
            @endif
        </section>

        {{-- Cycle: only staff with cycle.view, only if the customer opted in --}}
        @if ($cycle)
            <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-800">Cycle-aware suggestions <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-600">shared by the customer</span></h2>
                @include('admin.schedules._cycle-summary')

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-gray-600">Suggest for:</span>
                    @if ($cycle['today'])
                        <a href="{{ route('admin.schedules.suggestions', $customer) }}" class="{{ $tab($requestedPhase === null) }}">Today ({{ $cycle['today']['phase']->label() }})</a>
                    @endif
                    @foreach (\App\Enums\CyclePhase::cases() as $option)
                        <a href="{{ route('admin.schedules.suggestions', [$customer, 'phase' => $option->value]) }}" class="{{ $tab($requestedPhase === $option->value) }}">{{ $option->label() }}</a>
                    @endforeach
                    <a href="{{ route('admin.schedules.suggestions', [$customer, 'phase' => 'none']) }}" class="{{ $tab($requestedPhase === 'none') }}">Ignore cycle</a>
                </div>
            </section>
        @endif

        {{-- Suggestions --}}
        @if ($suggestions->isEmpty())
            <section class="rounded-lg bg-white p-10 text-center text-sm text-gray-500 shadow-sm">
                Nothing left to suggest. Everything suitable is already in this customer's plan, or the library is empty / too restricted.
                @can('exercises.create')
                    <a href="{{ route('admin.exercises.create') }}" class="font-medium text-indigo-600 underline">Add exercises to the library</a>.
                @endcan
            </section>
        @else
            <p class="text-sm text-gray-600">
                Based on {{ $phase ? 'goal, level, limitations and the '.strtolower($phase->label()) : 'goal, level and limitations' }}.
                Exercises already in the plan are not shown. You decide what to assign.
            </p>

            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($suggestions as $group => $rows)
                    <section class="rounded-lg bg-white shadow-sm">
                        <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ \App\Models\MuscleGroup::label($group) }}</h3>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($rows as $row)
                                @php
                                    $exercise = $row['exercise'];
                                    $timed = in_array($exercise->muscle_group, ['cardio', 'mobility'], true);
                                @endphp
                                <li class="px-5 py-3">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-medium text-gray-900">{{ $exercise->name }}</p>
                                            <ul class="mt-1 space-y-0.5 text-xs text-gray-500">
                                                @foreach ($row['reasons'] as $reason)
                                                    <li>{{ $reason }}</li>
                                                @endforeach
                                            </ul>
                                        </div>

                                        @can('schedules.create')
                                            <form method="POST" action="{{ route('admin.schedules.items.store', $customer) }}" class="flex shrink-0 items-center gap-2">
                                                @csrf
                                                <input type="hidden" name="exercise_id" value="{{ $exercise->id }}">
                                                <input type="hidden" name="sets" value="{{ $timed ? 1 : 3 }}">
                                                @if ($timed)
                                                    <input type="hidden" name="duration_minutes" value="{{ $exercise->muscle_group === 'mobility' ? 10 : 20 }}">
                                                @else
                                                    <input type="hidden" name="reps" value="10">
                                                    <input type="hidden" name="rest_seconds" value="60">
                                                @endif
                                                <input type="hidden" name="return_to" value="suggestions">
                                                @if ($requestedPhase) <input type="hidden" name="phase" value="{{ $requestedPhase }}"> @endif
                                                <label class="sr-only" for="day-{{ $exercise->id }}">Day for {{ $exercise->name }}</label>
                                                <select id="day-{{ $exercise->id }}" name="days[]" class="rounded-md border-gray-300 py-1 text-xs shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                    @foreach ($days as $number => $name)
                                                        <option value="{{ $number }}" @selected($number === $today)>{{ substr($name, 0, 3) }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Add</button>
                                            </form>
                                        @endcan
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">
                Added with default sets and reps ({{ '3 × 10, or minutes for cardio and mobility' }}). Fine-tune them on the schedule page.
            </p>
        @endif

        <p class="text-xs text-gray-500">
            Suggestions are a starting point built from general fitness rules. They are not medical advice. Always use your judgement and check with a doctor where there is an injury, pregnancy or health condition.
        </p>
    </div>
</x-app-layout>
