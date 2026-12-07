@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.notes.index', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Notes</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">Edit note on {{ $customer->name }}</h1>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('admin.schedules.notes.update', [$customer, $note]) }}" class="mx-auto max-w-3xl space-y-4 rounded-lg bg-white p-5 shadow-sm">
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="type" value="Kind of note" />
                <select id="type" name="type" required class="{{ $input }}">
                    @foreach (\App\Models\ClientNote::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', $note->type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('type')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="noted_on" value="Date" />
                <input id="noted_on" name="noted_on" type="date" max="{{ now()->toDateString() }}" value="{{ old('noted_on', $note->noted_on->toDateString()) }}" required class="{{ $input }}">
                <x-input-error :messages="$errors->get('noted_on')" class="mt-1" />
            </div>
        </div>
        <div>
            <x-input-label for="body" value="Note" />
            <textarea id="body" name="body" rows="5" maxlength="2000" required class="{{ $input }}">{{ old('body', $note->body) }}</textarea>
            <x-input-error :messages="$errors->get('body')" class="mt-1" />
        </div>
        <div class="flex items-center gap-3">
            <x-primary-button>Save changes</x-primary-button>
            <a href="{{ route('admin.schedules.notes.index', $customer) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
