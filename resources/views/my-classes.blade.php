<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Classes</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if ($problem)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{{ $problem }} Ask the front desk if you need help.</div>
        @endif

        @forelse ($days as $date => $sessions)
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ \Illuminate\Support\Carbon::parse($date)->format('l, d M') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($sessions as $session)
                        @php
                            $booking = $mine->get($session->id);
                            $full = $session->taken_count >= $session->seats;
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <div>
                                <p class="font-medium text-gray-900">{{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} · {{ $session->gymClass->name }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ $session->gymClass->trainer?->name ?? 'Trainer to be announced' }} ·
                                    @if ($full) Full @else {{ $session->seats - $session->taken_count }} {{ str('place')->plural($session->seats - $session->taken_count) }} left @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                @if ($booking)
                                    @if ($booking->status === 'booked')
                                        <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Booked</span>
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Waitlist #{{ $positions[$booking->id] ?? '?' }}</span>
                                    @endif
                                    @can('my_bookings.book')
                                        <form method="POST" action="{{ route('my-classes.cancel', $booking) }}" onsubmit="return confirm('Cancel your place?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Cancel</button>
                                        </form>
                                    @endcan
                                @else
                                    @can('my_bookings.book')
                                        <form method="POST" action="{{ route('my-classes.book', $session) }}">
                                            @csrf
                                            <x-primary-button>{{ $full ? 'Join waitlist' : 'Book' }}</x-primary-button>
                                        </form>
                                    @endcan
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">No classes are scheduled in the next {{ config('gym.classes.booking_window_days') }} days.</p>
        @endforelse

        @if ($history->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Recent classes</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($history as $booking)
                        <li class="flex items-center justify-between gap-2 px-5 py-3">
                            <span class="text-gray-900">{{ $booking->session->gymClass->name }} · {{ $booking->session->starts_at->format('D, d M H:i') }}</span>
                            <span class="text-gray-500">{{ $booking->status_label }}@if ($booking->late_cancel) (late) @endif</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
