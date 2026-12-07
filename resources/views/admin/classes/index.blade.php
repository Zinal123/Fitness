@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Classes</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="rounded-lg bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-gray-500">Group classes members can book. Add dated sessions to a class to put it on the timetable.</p>
                <div class="flex shrink-0 gap-2">
                    <a href="{{ route('admin.sessions.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Timetable</a>
                    @can('classes.create')
                        <a href="{{ route('admin.classes.create') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New class</a>
                    @endcan
                </div>
            </div>

            <div class="divide-y divide-gray-100">
                @forelse ($classes as $class)
                    <div class="space-y-3 p-4" x-data="{ open: false }">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $class->name }}
                                    @unless ($class->is_active)
                                        <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                    @endunless
                                </p>
                                <p class="text-xs text-gray-500">
                                    {{ $class->trainer?->name ?? 'No trainer' }} · {{ $class->capacity }} places · {{ $class->duration_minutes }} min ·
                                    <a href="{{ route('admin.sessions.index', ['class' => $class->id]) }}" class="text-indigo-600 hover:underline">{{ $class->upcoming_sessions_count }} upcoming {{ str('session')->plural($class->upcoming_sessions_count) }}</a>
                                </p>
                            </div>
                            <div class="flex items-center gap-3 whitespace-nowrap text-sm">
                                @can('classes.create')
                                    @if ($class->is_active)
                                        <button type="button" @click="open = ! open" class="text-indigo-600 hover:underline">Add sessions</button>
                                    @endif
                                @endcan
                                @can('classes.edit')
                                    <a href="{{ route('admin.classes.edit', $class) }}" class="text-indigo-600 hover:underline">Edit</a>
                                @endcan
                                @can('classes.delete')
                                    <form method="POST" action="{{ route('admin.classes.destroy', $class) }}" onsubmit="return confirm('Delete class {{ addslashes($class->name) }}?')">
                                        @csrf @method('DELETE')
                                        <button class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                @endcan
                            </div>
                        </div>

                        @can('classes.create')
                            <form x-show="open" x-cloak method="POST" action="{{ route('admin.classes.sessions.store', $class) }}" class="flex flex-wrap items-end gap-3 rounded-md bg-gray-50 p-3">
                                @csrf
                                <div>
                                    <label class="text-xs text-gray-500" for="date-{{ $class->id }}">First date</label>
                                    <input id="date-{{ $class->id }}" name="date" type="date" required min="{{ now()->toDateString() }}" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="text-xs text-gray-500" for="time-{{ $class->id }}">Start time</label>
                                    <input id="time-{{ $class->id }}" name="time" type="time" required value="07:00" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="text-xs text-gray-500" for="weeks-{{ $class->id }}">Repeat weekly for</label>
                                    <select id="weeks-{{ $class->id }}" name="weeks" class="{{ $input }}">
                                        @foreach (range(1, (int) config('gym.classes.max_repeat_weeks')) as $w)
                                            <option value="{{ $w }}">{{ $w }} {{ str('week')->plural($w) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-primary-button>Add</x-primary-button>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="p-8 text-center text-sm text-gray-500">No classes yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
