{{-- Fields shared by "assign" and "edit". Expects: $exercises; optional $item --}}
@php
    $editing = isset($item);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<div>
    <x-input-label for="exercise_id" value="Exercise" />
    <select id="exercise_id" name="exercise_id" required class="{{ $input }}">
        <option value="">Choose an exercise…</option>
        @foreach ($exercises->groupBy('muscle_group') as $group => $list)
            <optgroup label="{{ \App\Models\MuscleGroup::label($group) }}">
                @foreach ($list as $exercise)
                    <option value="{{ $exercise->id }}" @selected((int) old('exercise_id', $item->exercise_id ?? 0) === $exercise->id)>{{ $exercise->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('exercise_id')" class="mt-2" />
</div>

<div class="grid grid-cols-2 gap-3">
    <div>
        <x-input-label for="sets" value="Sets" />
        <input id="sets" name="sets" type="number" min="1" max="20" required value="{{ old('sets', $item->sets ?? 3) }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('sets')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="reps" value="Reps" />
        <input id="reps" name="reps" type="number" min="1" max="200" value="{{ old('reps', $item->reps ?? '') }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('reps')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="duration_minutes" value="Or minutes" />
        <input id="duration_minutes" name="duration_minutes" type="number" min="1" max="300" value="{{ old('duration_minutes', $item->duration_minutes ?? '') }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('duration_minutes')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="rest_seconds" value="Rest (sec)" />
        <input id="rest_seconds" name="rest_seconds" type="number" min="0" max="600" value="{{ old('rest_seconds', $item->rest_seconds ?? 60) }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('rest_seconds')" class="mt-2" />
    </div>
</div>

<div>
    <x-input-label for="notes" value="Notes for the customer (optional)" />
    <textarea id="notes" name="notes" rows="2" maxlength="500" placeholder="e.g. Keep your back straight, slow tempo" class="{{ $input }}">{{ old('notes', $item->notes ?? '') }}</textarea>
    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
</div>
