@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Class timetable</h1>
    </x-slot>

    <div class="space-y-6">
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
            <div>
                <label class="text-xs text-gray-500" for="class">Class</label>
                <select id="class" name="class" class="{{ $input }}">
                    <option value="">All classes</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}" @selected((string) $filters['class'] === (string) $class->id)>{{ $class->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500" for="from">From</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="{{ $input }}">
            </div>
            <div>
                <label class="text-xs text-gray-500" for="to">To</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="{{ $input }}">
            </div>
            <x-primary-button>Show</x-primary-button>
            <a href="{{ route('admin.classes.index') }}" class="ms-auto text-sm text-indigo-600 hover:underline">Manage classes</a>
        </form>

        @forelse ($days as $date => $sessions)
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ \Illuminate\Support\Carbon::parse($date)->format('l, d M Y') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($sessions as $session)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <div>
                                <p class="font-medium text-gray-900">
                                    {{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} · {{ $session->gymClass->name }}
                                    @if ($session->isCancelled())
                                        <span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Cancelled</span>
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">{{ $session->gymClass->trainer?->name ?? 'No trainer' }}</p>
                            </div>
                            <div class="flex items-center gap-4 text-gray-600">
                                <span>{{ $session->booked_count }}/{{ $session->seats }} booked @if ($session->waitlist_count) · {{ $session->waitlist_count }} waiting @endif</span>
                                @can('bookings.view')
                                    <a href="{{ route('admin.sessions.show', $session) }}" class="text-indigo-600 hover:underline">Roster</a>
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">No sessions in this period.</p>
        @endforelse
    </div>
</x-app-layout>
