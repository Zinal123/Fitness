{{-- The fields of one meal. Expects: $input (css), optional $meal (when editing; shows one weekday instead of several). --}}
@php($meal ??= null)

@if ($meal)
    <div>
        <x-input-label for="day_of_week" value="Day" />
        <select id="day_of_week" name="day_of_week" class="{{ $input }}">
            @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                <option value="{{ $number }}" @selected((int) old('day_of_week', $meal->day_of_week) === $number)>{{ $name }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('day_of_week')" class="mt-1" />
    </div>
@else
    <fieldset>
        <legend class="block text-sm font-medium text-gray-700">Days</legend>
        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
            @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                <label class="flex items-center gap-1.5 text-sm text-gray-700">
                    <input type="checkbox" name="days[]" value="{{ $number }}" @checked(in_array($number, array_map('intval', old('days', [])), true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    {{ substr($name, 0, 3) }}
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('days')" class="mt-1" />
    </fieldset>
@endif

<div>
    <x-input-label for="meal_type" value="Meal" />
    <select id="meal_type" name="meal_type" class="{{ $input }}">
        @foreach (\App\Models\DietMeal::TYPES as $value => $label)
            <option value="{{ $value }}" @selected(old('meal_type', $meal?->meal_type) === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('meal_type')" class="mt-1" />
</div>

<div>
    <x-input-label for="description" value="What to eat" />
    <input id="description" name="description" type="text" maxlength="300" required placeholder="e.g. 2 egg omelette, 1 slice brown bread, a banana" value="{{ old('description', $meal?->description) }}" class="{{ $input }}">
    <x-input-error :messages="$errors->get('description')" class="mt-1" />
</div>

<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach (['calories' => 'Calories (kcal)', 'protein_g' => 'Protein (g)', 'carbs_g' => 'Carbs (g)', 'fat_g' => 'Fat (g)'] as $field => $label)
        <div>
            <x-input-label :for="$field" :value="$label" />
            <input id="{{ $field }}" name="{{ $field }}" type="number" min="0" value="{{ old($field, $meal?->{$field}) }}" class="{{ $input }}">
            <x-input-error :messages="$errors->get($field)" class="mt-1" />
        </div>
    @endforeach
</div>
