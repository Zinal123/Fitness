{{-- Shared by create and edit. Expects: $action, optional $exercise --}}
@php
    $editing = isset($exercise);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="name" value="Name" />
            <input id="name" name="name" type="text" value="{{ old('name', $exercise->name ?? '') }}" required class="{{ $input }}">
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="muscle_group" value="Muscle group" />
                <select id="muscle_group" name="muscle_group" required class="{{ $input }}">
                    <option value="">Choose…</option>
                    @foreach (\App\Models\MuscleGroup::grouped([$exercise->muscle_group ?? null]) as $part => $groups)
                        <optgroup label="{{ $part }}">
                            @foreach ($groups as $value => $label)
                                <option value="{{ $value }}" @selected(old('muscle_group', $exercise->muscle_group ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('muscle_group')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="equipment" value="Equipment" />
                <input id="equipment" name="equipment" type="text" value="{{ old('equipment', $exercise->equipment ?? '') }}" placeholder="e.g. Barbell, bench" class="{{ $input }}">
                <x-input-error :messages="$errors->get('equipment')" class="mt-2" />
            </div>
        </div>

        <div class="space-y-4 rounded-md bg-indigo-50/50 p-4">
            <div>
                <p class="text-sm font-semibold text-gray-800">Who is it for?</p>
                <p class="text-xs text-gray-500">These tags let the system suggest the right exercises for each customer's goal, level, injuries and cycle phase.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="intensity" value="Intensity" />
                    <select id="intensity" name="intensity" class="{{ $input }}">
                        @foreach (\App\Models\Exercise::INTENSITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('intensity', $exercise->intensity ?? 'moderate') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('intensity')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="difficulty" value="Difficulty" />
                    <select id="difficulty" name="difficulty" class="{{ $input }}">
                        @foreach (\App\Models\Exercise::DIFFICULTIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('difficulty', $exercise->difficulty ?? 'beginner') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('difficulty')" class="mt-2" />
                </div>
            </div>

            <fieldset>
                <legend class="text-sm font-medium text-gray-700">Good for these goals</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\FitnessProfile::GOALS as $value => $label)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="goals[]" value="{{ $value }}" @checked(in_array($value, old('goals', $exercise->goals ?? []), true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="text-sm font-medium text-gray-700">Avoid if the customer has</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\FitnessProfile::LIMITATIONS as $value => $label)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="avoid_for[]" value="{{ $value }}" @checked(in_array($value, old('avoid_for', $exercise->avoid_for ?? []), true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        <div>
            <x-input-label for="description" value="How to perform it" />
            <textarea id="description" name="description" rows="4" class="{{ $input }}">{{ old('description', $exercise->description ?? '') }}</textarea>
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="video_url" value="Video link (optional)" />
            <input id="video_url" name="video_url" type="url" value="{{ old('video_url', $exercise->video_url ?? '') }}" placeholder="https://" class="{{ $input }}">
            <x-input-error :messages="$errors->get('video_url')" class="mt-2" />
        </div>

        <div>
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $exercise->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                Active (trainers can assign it to customers)
            </label>
            <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Add exercise' }}</x-primary-button>
        <a href="{{ route('admin.exercises.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
