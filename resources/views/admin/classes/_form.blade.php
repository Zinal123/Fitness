{{-- Shared by create and edit. Expects: $action, $trainers, optional $gymClass --}}
@php
    $editing = isset($gymClass);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="name" value="Class name" />
            <input id="name" name="name" type="text" value="{{ old('name', $gymClass->name ?? '') }}" required maxlength="100" placeholder="e.g. Morning Yoga" class="{{ $input }}">
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="description" value="Description (optional)" />
            <textarea id="description" name="description" rows="3" maxlength="1000" class="{{ $input }}">{{ old('description', $gymClass->description ?? '') }}</textarea>
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <x-input-label for="trainer_id" value="Trainer" />
                <select id="trainer_id" name="trainer_id" class="{{ $input }}">
                    <option value="">Not assigned</option>
                    @foreach ($trainers as $trainer)
                        <option value="{{ $trainer->id }}" @selected((string) old('trainer_id', $gymClass->trainer_id ?? '') === (string) $trainer->id)>{{ $trainer->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('trainer_id')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="capacity" value="Places" />
                <input id="capacity" name="capacity" type="number" min="1" max="500" required value="{{ old('capacity', $gymClass->capacity ?? 10) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('capacity')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="duration_minutes" value="Length (minutes)" />
                <input id="duration_minutes" name="duration_minutes" type="number" min="10" max="480" required value="{{ old('duration_minutes', $gymClass->duration_minutes ?? 60) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('duration_minutes')" class="mt-2" />
            </div>
        </div>

        <div>
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $gymClass->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                Active (shown to members and open for new sessions)
            </label>
            <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create class' }}</x-primary-button>
        <a href="{{ route('admin.classes.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
