@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.teaching.index') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; My classes</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">{{ $gymClass->name }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <p class="text-sm text-gray-600">
            {{ $gymClass->duration_minutes }} min · {{ $gymClass->capacity }} places by default
            @unless ($gymClass->is_active)
                · <span class="font-medium text-amber-700">Inactive: ask an admin to switch it on before adding sessions</span>
            @endunless
        </p>

        @can('teaching.manage')
            @if ($gymClass->is_active)
                <form method="POST" action="{{ route('admin.teaching.sessions.store', $gymClass) }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-5 shadow-sm">
                    @csrf
                    <div>
                        <label class="text-xs text-gray-500" for="date">First date</label>
                        <input id="date" name="date" type="date" min="{{ now()->toDateString() }}" value="{{ old('date') }}" required class="{{ $input }}">
                        <x-input-error :messages="$errors->get('date')" class="mt-1" />
                    </div>
                    <div>
                        <label class="text-xs text-gray-500" for="time">Start time</label>
                        <input id="time" name="time" type="time" value="{{ old('time') }}" required class="{{ $input }}">
                        <x-input-error :messages="$errors->get('time')" class="mt-1" />
                    </div>
                    <div>
                        <label class="text-xs text-gray-500" for="weeks">Repeat weekly for</label>
                        <div class="flex items-center gap-2">
                            <input id="weeks" name="weeks" type="number" min="1" max="{{ $maxWeeks }}" value="{{ old('weeks', 1) }}" required class="{{ $input }} w-20">
                            <span class="text-sm text-gray-500">{{ str('week')->plural(1) }} (1 to {{ $maxWeeks }})</span>
                        </div>
                        <x-input-error :messages="$errors->get('weeks')" class="mt-1" />
                    </div>
                    <x-primary-button>Add to the timetable</x-primary-button>
                </form>
            @endif
        @endcan

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Coming up</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($upcoming as $session)
                    @php($seats = $session->seats)
                    <li class="space-y-3 px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="font-medium text-gray-900">{{ $session->starts_at->format('D, d M Y') }} · {{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }}</span>
                            <span class="flex items-center gap-3">
                                @if ($session->isCancelled())
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Cancelled{{ $session->cancel_reason ? ': '.$session->cancel_reason : '' }}</span>
                                @else
                                    <span class="tabular-nums {{ $session->booked_count >= $seats ? 'font-medium text-amber-600' : 'text-gray-600' }}">{{ $session->booked_count }}/{{ $seats }} booked</span>
                                    @if ($session->waitlist_count)
                                        <span class="text-xs text-gray-500">{{ $session->waitlist_count }} waiting</span>
                                    @endif
                                @endif
                                @can('bookings.view')
                                    <a href="{{ route('admin.sessions.show', $session) }}" class="text-indigo-600 hover:underline">Roster</a>
                                @endcan
                            </span>
                        </div>

                        @can('teaching.manage')
                            @unless ($session->isCancelled())
                                <div class="flex flex-wrap items-end gap-6">
                                    <form method="POST" action="{{ route('admin.teaching.sessions.capacity', $session) }}" class="flex items-end gap-2">
                                        @csrf @method('PATCH')
                                        <div>
                                            <label class="text-xs text-gray-500" for="capacity-{{ $session->id }}">Places for this session</label>
                                            <input id="capacity-{{ $session->id }}" name="capacity" type="number" min="1" max="500" value="{{ $session->capacity }}" placeholder="{{ $gymClass->capacity }}" class="{{ $input }} w-28">
                                        </div>
                                        <x-secondary-button type="submit">Save</x-secondary-button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.teaching.sessions.cancel', $session) }}" class="flex items-end gap-2" onsubmit="return confirm('Cancel this session and tell everyone booked?')">
                                        @csrf @method('PATCH')
                                        <div>
                                            <label class="text-xs text-gray-500" for="reason-{{ $session->id }}">Cancel this session</label>
                                            <input id="reason-{{ $session->id }}" name="reason" type="text" maxlength="255" placeholder="Reason (optional)" class="{{ $input }}">
                                        </div>
                                        <x-danger-button type="submit">Cancel</x-danger-button>
                                    </form>
                                </div>
                                <x-input-error :messages="$errors->get('capacity_'.$session->id)" />
                            @endunless
                        @endcan
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-gray-500">No sessions are on the timetable.</li>
                @endforelse
            </ul>
        </section>

        @if ($past->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Recent sessions</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($past as $session)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <span class="font-medium text-gray-900">{{ $session->starts_at->format('D, d M Y · H:i') }}</span>
                            <span class="flex items-center gap-3 text-gray-600">
                                @if ($session->isCancelled())
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Cancelled</span>
                                @else
                                    {{ $session->booked_count }} booked · {{ $session->attended_count }} came
                                @endif
                                @can('bookings.view')
                                    <a href="{{ route('admin.sessions.show', $session) }}" class="text-indigo-600 hover:underline">Roster</a>
                                @endcan
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
