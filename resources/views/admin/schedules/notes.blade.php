@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $type) => match ($type) {
        'injury' => 'bg-red-100 text-red-700',
        'goal' => 'bg-green-100 text-green-700',
        'session' => 'bg-indigo-100 text-indigo-700',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Schedule</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">Notes on {{ $customer->name }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-xs text-gray-500">Only the trainers and admins who work with {{ $customer->name }} can read these. {{ $customer->name }} cannot see them, and the text is stored encrypted.</p>

        @can('client_notes.create')
            <form method="POST" action="{{ route('admin.schedules.notes.store', $customer) }}" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
                @csrf
                <h2 class="font-semibold text-gray-800">Add a note</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="type" value="Kind of note" />
                        <select id="type" name="type" required class="{{ $input }}">
                            @foreach (\App\Models\ClientNote::TYPES as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', 'session') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('type')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="noted_on" value="Date" />
                        <input id="noted_on" name="noted_on" type="date" max="{{ now()->toDateString() }}" value="{{ old('noted_on', now()->toDateString()) }}" required class="{{ $input }}">
                        <x-input-error :messages="$errors->get('noted_on')" class="mt-1" />
                    </div>
                </div>
                <div>
                    <x-input-label for="body" value="Note" />
                    <textarea id="body" name="body" rows="4" maxlength="2000" required placeholder="e.g. Left knee felt tight on squats, swapped for leg press" class="{{ $input }}">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>
                <x-primary-button>Save note</x-primary-button>
            </form>
        @endcan

        <nav class="flex flex-wrap gap-2" aria-label="Filter notes">
            <a href="{{ route('admin.schedules.notes.index', $customer) }}" class="rounded-full px-3 py-1 text-sm {{ $type === null ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">All</a>
            @foreach (\App\Models\ClientNote::TYPES as $value => $label)
                <a href="{{ route('admin.schedules.notes.index', [$customer, 'type' => $value]) }}" class="rounded-full px-3 py-1 text-sm {{ $type === $value ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <section class="rounded-lg bg-white shadow-sm">
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($notes as $note)
                    <li class="space-y-2 px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="flex items-center gap-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($note->type) }}">{{ $note->type_label }}</span>
                                <span class="font-medium text-gray-900">{{ $note->noted_on->format('D, d M Y') }}</span>
                                <span class="text-xs text-gray-500">by {{ $note->author?->name ?? 'a former staff member' }}</span>
                            </span>
                            <span class="flex items-center gap-3">
                                @can('update', $note)
                                    <a href="{{ route('admin.schedules.notes.edit', [$customer, $note]) }}" class="text-indigo-600 hover:underline">Edit</a>
                                @endcan
                                @can('delete', $note)
                                    <form method="POST" action="{{ route('admin.schedules.notes.destroy', [$customer, $note]) }}" onsubmit="return confirm('Delete this note?')">
                                        @csrf @method('DELETE')
                                        <button class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </span>
                        </div>
                        <p class="whitespace-pre-line text-gray-700">{{ $note->body }}</p>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-gray-500">{{ $type ? 'No notes of this kind.' : 'No notes about '.$customer->name.' yet.' }}</li>
                @endforelse
            </ul>
            @if ($notes->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $notes->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
