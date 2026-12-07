@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $open = ! $session->isCancelled() && ! $session->hasStarted();
    $badge = fn (string $status) => match ($status) {
        'attended' => 'bg-green-100 text-green-700',
        'no_show' => 'bg-red-100 text-red-700',
        default => 'bg-indigo-100 text-indigo-700',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">{{ $session->gymClass->name }} · {{ $session->starts_at->format('D, d M Y H:i') }}</h1>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        <div class="space-y-3 rounded-lg bg-white p-5 shadow-sm text-sm">
            <p class="text-gray-600">
                {{ $session->gymClass->trainer?->name ?? 'No trainer' }} · {{ $holders->count() }}/{{ $session->seats }} places taken · {{ $waitlist->count() }} on the waitlist
                @if ($session->isCancelled())
                    · <span class="font-medium text-red-700">Cancelled{{ $session->cancel_reason ? ': '.$session->cancel_reason : '' }}</span>
                @endif
            </p>

            @if ($open)
                <div class="flex flex-wrap items-end gap-6">
                    @can('classes.edit')
                        <form method="POST" action="{{ route('admin.sessions.capacity', $session) }}" class="flex items-end gap-2">
                            @csrf @method('PATCH')
                            <div>
                                <label class="text-xs text-gray-500" for="capacity">Places for this session</label>
                                <input id="capacity" name="capacity" type="number" min="1" max="500" value="{{ $session->capacity }}" placeholder="{{ $session->gymClass->capacity }}" class="{{ $input }} w-28">
                            </div>
                            <x-secondary-button type="submit">Save</x-secondary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.sessions.cancel', $session) }}" class="flex items-end gap-2" onsubmit="return confirm('Cancel this session and tell everyone booked?')">
                            @csrf @method('PATCH')
                            <div>
                                <label class="text-xs text-gray-500" for="reason">Cancel this session</label>
                                <input id="reason" name="reason" type="text" maxlength="255" placeholder="Reason (optional)" class="{{ $input }}">
                            </div>
                            <x-danger-button type="submit">Cancel session</x-danger-button>
                        </form>
                    @endcan
                </div>
                <x-input-error :messages="$errors->get('capacity')" />
            @endif
        </div>

        @if ($open)
            @can('bookings.create')
                <form method="POST" action="{{ route('admin.bookings.store', $session) }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-5 shadow-sm">
                    @csrf
                    <div class="min-w-64 flex-1">
                        <label class="text-xs text-gray-500" for="customer_id">Add a member</label>
                        <select id="customer_id" name="customer_id" required class="{{ $input }} w-full">
                            <option value="">Choose a member…</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}" @selected((string) old('customer_id') === (string) $member->id)>{{ $member->name }} ({{ $member->email }})</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('customer_id')" class="mt-2" />
                    </div>
                    <x-primary-button>Book in</x-primary-button>
                </form>
            @endcan
        @endif

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Places</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($holders as $booking)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                        <span class="font-medium text-gray-900">{{ $booking->customer->name }} <span class="text-xs font-normal text-gray-500">{{ $booking->customer->email }}</span></span>
                        <span class="flex items-center gap-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($booking->status) }}">{{ $booking->status_label }}</span>
                            @can('bookings.edit')
                                @if ($canMark)
                                    <form method="POST" action="{{ route('admin.bookings.attended', $booking) }}">@csrf @method('PATCH')<button class="text-green-700 hover:underline">Came</button></form>
                                    <form method="POST" action="{{ route('admin.bookings.no-show', $booking) }}">@csrf @method('PATCH')<button class="text-red-600 hover:underline">No-show</button></form>
                                @endif
                                @if ($open && $booking->status === 'booked')
                                    <form method="POST" action="{{ route('admin.bookings.destroy', $booking) }}" onsubmit="return confirm('Cancel this place?')">@csrf @method('DELETE')<button class="text-gray-600 hover:underline">Cancel place</button></form>
                                @endif
                            @endcan
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-gray-500">Nobody booked yet.</li>
                @endforelse
            </ul>
        </section>

        @if ($waitlist->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Waitlist</h2>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach ($waitlist as $booking)
                        <li class="flex items-center justify-between gap-2 px-5 py-3">
                            <span class="font-medium text-gray-900">{{ $loop->iteration }}. {{ $booking->customer->name }}</span>
                            @can('bookings.edit')
                                <form method="POST" action="{{ route('admin.bookings.destroy', $booking) }}">@csrf @method('DELETE')<button class="text-gray-600 hover:underline">Remove</button></form>
                            @endcan
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($cancelled->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Cancelled</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($cancelled as $booking)
                        <li class="flex items-center justify-between gap-2 px-5 py-3 text-gray-600">
                            <span>{{ $booking->customer->name }}</span>
                            <span>
                                {{ $booking->cancelled_at?->format('d M H:i') }}
                                @if ($booking->late_cancel) <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Late</span> @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <a href="{{ route('admin.sessions.index', ['class' => $session->gym_class_id]) }}" class="text-sm text-gray-600 hover:underline">&larr; Back to timetable</a>
    </div>
</x-app-layout>
