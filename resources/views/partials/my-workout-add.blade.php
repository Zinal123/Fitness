{{--
    "Add my own exercise" on My schedule. Needs $library (exercises the member may add, by muscle group name),
    $cautions (exercise id => the member's limitations that speak against it), $selected (the day on screen).
--}}
@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    // Typed values come back only to this form, not to the "edit" forms of the cards above.
    $retry = old('form') === 'add';
    $picked = (int) ($retry ? old('exercise_id') : request()->query('add', 0));
    $pickedDays = $retry ? array_map('intval', (array) old('days', [])) : [$selected];
    $open = $retry || request()->has('add');
    $value = fn (string $field, $default = '') => $retry ? old($field) : $default;
@endphp

<details id="add" class="scroll-mt-24 rounded-lg bg-white shadow-sm" @if ($open) open @endif>
    <summary class="cursor-pointer px-5 py-4 font-semibold text-gray-800">Add my own exercise</summary>

    @if ($library->isEmpty())
        <p class="border-t border-gray-100 p-5 text-sm text-gray-500">The gym's exercise library has nothing to add yet.</p>
    @else
        <form method="POST" action="{{ route('my-schedule.exercises.store') }}" class="space-y-4 border-t border-gray-100 p-5">
            @csrf
            <input type="hidden" name="form" value="add">

            <p class="text-sm text-gray-600">
                It is added after your trainer's exercises and repeats every week. Your trainer can see what you add, including your note.
                @can('my_body_chart.view')
                    <a href="{{ route('my-body-chart') }}" class="text-indigo-600 hover:underline">Browse exercises by muscle</a>
                @endcan
            </p>

            <label class="block text-sm font-medium text-gray-700">Exercise
                <select name="exercise_id" required class="{{ $input }}">
                    <option value="">Choose an exercise…</option>
                    @foreach ($library as $group => $list)
                        <optgroup label="{{ $group }}">
                            @foreach ($list as $exercise)
                                <option value="{{ $exercise->id }}" @selected($picked === $exercise->id)>{{ $exercise->name }}@if (isset($cautions[$exercise->id])) (take care: {{ implode(', ', $cautions[$exercise->id]) }})@endif</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>

            <fieldset>
                <legend class="text-sm font-medium text-gray-700">Days</legend>
                <div class="mt-2 flex flex-wrap gap-3">
                    @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                        <label class="flex items-center gap-1.5 text-sm text-gray-700">
                            <input type="checkbox" name="days[]" value="{{ $number }}" class="rounded border-gray-300 text-indigo-600" @checked(in_array($number, $pickedDays, true))>
                            {{ substr($name, 0, 3) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <label class="block text-sm font-medium text-gray-700">Sets <input type="number" name="sets" min="1" max="20" required value="{{ $value('sets', 3) }}" class="{{ $input }}"></label>
                <label class="block text-sm font-medium text-gray-700">Reps <input type="number" name="reps" min="1" max="200" value="{{ $value('reps') }}" class="{{ $input }}"></label>
                <label class="block text-sm font-medium text-gray-700">Or minutes <input type="number" name="duration_minutes" min="1" max="300" value="{{ $value('duration_minutes') }}" class="{{ $input }}"></label>
                <label class="block text-sm font-medium text-gray-700">Rest (sec) <input type="number" name="rest_seconds" min="0" max="600" value="{{ $value('rest_seconds', 60) }}" class="{{ $input }}"></label>
            </div>

            <label class="block text-sm font-medium text-gray-700">My note (optional) <input name="notes" maxlength="500" value="{{ $value('notes') }}" class="{{ $input }}"></label>

            @if ($cautions !== [])
                <label class="flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
                    <input type="checkbox" name="accept_caution" value="1" class="mt-0.5 rounded border-amber-400">
                    <span>Add it anyway. Only for an exercise marked "take care", after a trainer has said it is fine for you.</span>
                </label>
            @endif

            <x-primary-button>Add to my week</x-primary-button>
        </form>
    @endif
</details>
