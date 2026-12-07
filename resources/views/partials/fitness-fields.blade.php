{{-- Shared by the customer's "My fitness profile" and the trainer's profile page. Expects: $profile --}}
@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $checkedLimitations = old('limitations', $profile->limitations ?? []);
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <fieldset id="goals">
        <legend class="block text-sm font-medium text-gray-700">Goals (pick one or more; the first is your main goal)</legend>
        {{-- Sent even when nothing is ticked, so clearing every box clears the goals. --}}
        <input type="hidden" name="goals[]" value="">
        <div class="mt-2 grid gap-1 sm:grid-cols-2">
            @foreach (\App\Models\FitnessProfile::GOALS as $value => $label)
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="goals[]" value="{{ $value }}" @checked(in_array($value, old('goals', $profile->goalList()), true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    {{ $label }}
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('goals')" class="mt-2" />
        <x-input-error :messages="$errors->get('goals.*')" class="mt-2" />
    </fieldset>
    <div>
        <x-input-label for="experience" value="Training experience" />
        <select id="experience" name="experience" class="{{ $input }}">
            <option value="">Not set</option>
            @foreach (\App\Models\FitnessProfile::EXPERIENCE as $value => $label)
                <option value="{{ $value }}" @selected(old('experience', $profile->experience) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('experience')" class="mt-2" />
    </div>
</div>

<div class="grid gap-4 sm:grid-cols-4">
    <div>
        <x-input-label for="height_cm" value="Height (cm)" />
        <input id="height_cm" name="height_cm" type="number" min="100" max="250" value="{{ old('height_cm', $profile->height_cm) }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('height_cm')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="weight_kg" value="Weight (kg)" />
        <input id="weight_kg" name="weight_kg" type="number" step="0.1" min="25" max="300" value="{{ old('weight_kg', $profile->weight_kg !== null ? (float) $profile->weight_kg : '') }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('weight_kg')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="target_weight_kg" value="Target weight (kg)" />
        <input id="target_weight_kg" name="target_weight_kg" type="number" step="0.1" min="25" max="300" value="{{ old('target_weight_kg', $profile->target_weight_kg !== null ? (float) $profile->target_weight_kg : '') }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('target_weight_kg')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="days_per_week" value="Days / week" />
        <input id="days_per_week" name="days_per_week" type="number" min="1" max="7" value="{{ old('days_per_week', $profile->days_per_week) }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('days_per_week')" class="mt-2" />
    </div>
</div>

<fieldset>
    <legend class="text-sm font-medium text-gray-700">Injuries or conditions we should plan around</legend>
    <div class="mt-2 grid gap-2 sm:grid-cols-2">
        @foreach (\App\Models\FitnessProfile::LIMITATIONS as $value => $label)
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="limitations[]" value="{{ $value }}" @checked(in_array($value, $checkedLimitations, true))
                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                {{ $label }}
            </label>
        @endforeach
    </div>
    <x-input-error :messages="$errors->get('limitations.*')" class="mt-2" />
</fieldset>

<div>
    <x-input-label for="notes" value="Anything else we should know?" />
    <textarea id="notes" name="notes" rows="3" maxlength="1000" placeholder="e.g. wants to tone legs before a wedding, sits at a desk all day" class="{{ $input }}">{{ old('notes', $profile->notes) }}</textarea>
    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
</div>
