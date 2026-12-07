{{-- The trainer's own dashboard blocks. Expects $trainerPanel (see App\Services\TrainerDashboard). --}}
@php
    $quietDays = \App\Services\TrainerDashboard::QUIET_DAYS;
@endphp

<div class="grid gap-4 sm:grid-cols-3">
    <a href="{{ route('admin.schedules.index') }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
        <p class="text-sm text-gray-500">My clients</p>
        <p class="mt-1 text-3xl font-bold text-gray-900">{{ $trainerPanel['clients'] }}</p>
    </a>
    <a href="{{ route('admin.schedules.index') }}" class="rounded-lg bg-white p-5 shadow-sm hover:bg-gray-50">
        <p class="text-sm text-gray-500">Waiting for a workout plan</p>
        <p class="mt-1 text-3xl font-bold {{ $trainerPanel['withoutPlan'] ? 'text-amber-600' : 'text-green-600' }}">{{ $trainerPanel['withoutPlan'] }}</p>
    </a>
    @if ($trainerPanel['quiet'] !== null)
        <div class="rounded-lg bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-500">Not seen for {{ $quietDays }}+ days</p>
            <p class="mt-1 text-3xl font-bold {{ $trainerPanel['quietTotal'] ? 'text-amber-600' : 'text-green-600' }}">{{ $trainerPanel['quietTotal'] }}</p>
        </div>
    @endif
</div>

@if ($trainerPanel['clients'] === 0)
    <div class="rounded-lg bg-white p-6 text-sm text-gray-500 shadow-sm">No clients are assigned to you yet. Ask an admin to assign some on their Edit user page.</div>
@endif

@if ($trainerPanel['today'] !== null && $trainerPanel['clients'] > 0)
    <section class="rounded-lg bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <h3 class="font-semibold text-gray-800">Clients training today · {{ now()->format('l') }}</h3>
            <a href="{{ route('admin.schedules.index') }}" class="text-sm text-indigo-600 hover:underline">All clients</a>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($trainerPanel['today'] as $row)
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <a href="{{ route('admin.schedules.show', $row['customer']) }}" class="flex items-center gap-3 hover:underline">
                        <img src="{{ $row['customer']->avatar_url }}" alt="" class="h-8 w-8 rounded-full object-cover">
                        <span class="font-medium text-gray-900">{{ $row['customer']->name }}</span>
                    </a>
                    <span class="flex items-center gap-3">
                        @if ($row['inside'])
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">In the gym now</span>
                        @elseif ($row['visited'])
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Visited today</span>
                        @endif
                        <span class="tabular-nums {{ $row['done'] === $row['planned'] ? 'font-medium text-green-600' : 'text-gray-600' }}">{{ $row['done'] }}/{{ $row['planned'] }} done</span>
                    </span>
                </li>
            @empty
                <li class="px-5 py-6 text-gray-500">None of your clients has a workout planned for today.</li>
            @endforelse
        </ul>
    </section>
@endif

@if ($trainerPanel['quiet'] !== null && $trainerPanel['quietTotal'] > 0)
    <section class="rounded-lg bg-white shadow-sm">
        <div class="border-b border-gray-100 px-5 py-4">
            <h3 class="font-semibold text-gray-800">Worth a message</h3>
            <p class="text-xs text-gray-500">Clients who have not been to the gym for {{ $quietDays }} days or more.</p>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($trainerPanel['quiet'] as $row)
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <a href="{{ route('admin.schedules.attendance', $row['customer']) }}" class="flex items-center gap-3 hover:underline">
                        <img src="{{ $row['customer']->avatar_url }}" alt="" class="h-8 w-8 rounded-full object-cover">
                        <span class="font-medium text-gray-900">{{ $row['customer']->name }}</span>
                    </a>
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">
                        {{ $row['days'] === null ? 'Never visited' : $row['days'].' days ago' }}
                    </span>
                </li>
            @endforeach
        </ul>
        @if ($trainerPanel['quietTotal'] > $trainerPanel['quiet']->count())
            <p class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">and {{ $trainerPanel['quietTotal'] - $trainerPanel['quiet']->count() }} more. See the Last visit column in <a href="{{ route('admin.schedules.index') }}" class="text-indigo-600 hover:underline">Client schedules</a>.</p>
        @endif
    </section>
@endif

@if ($trainerPanel['classes'] !== null)
    <section class="rounded-lg bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <h3 class="font-semibold text-gray-800">My classes · next 7 days</h3>
            <span class="flex items-center gap-4 text-sm">
                @can('teaching.view')
                    <a href="{{ route('admin.teaching.index') }}" class="text-indigo-600 hover:underline">Manage my classes</a>
                @endcan
                @can('classes.view')
                    <a href="{{ route('admin.sessions.index') }}" class="text-gray-500 hover:underline">Timetable</a>
                @endcan
            </span>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($trainerPanel['classes'] as $session)
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <span>
                        <span class="font-medium text-gray-900">{{ $session->gymClass->name }}</span>
                        <span class="block text-xs text-gray-500">{{ $session->starts_at->format('D, d M') }} · {{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }}</span>
                    </span>
                    <span class="flex items-center gap-3">
                        <span class="tabular-nums {{ $session->taken_count >= $session->seats ? 'font-medium text-amber-600' : 'text-gray-600' }}">{{ $session->taken_count }}/{{ $session->seats }} booked</span>
                        @can('bookings.view')
                            <a href="{{ route('admin.sessions.show', $session) }}" class="text-indigo-600 hover:underline">Roster</a>
                        @endcan
                    </span>
                </li>
            @empty
                <li class="px-5 py-6 text-gray-500">You have no classes in the next 7 days.</li>
            @endforelse
        </ul>
    </section>
@endif
