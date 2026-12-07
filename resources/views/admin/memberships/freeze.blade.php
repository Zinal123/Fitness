@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $min = max(1, (int) config('gym.freeze.min_days'));
    $perFreeze = (int) config('gym.freeze.max_days_per_freeze');
    $startMin = max(now()->startOfDay(), $membership->starts_on)->toDateString();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Freeze membership</h1>
    </x-slot>

    <div class="max-w-2xl space-y-6">
        <form method="POST" action="{{ route('admin.memberships.freeze.store', $membership) }}" class="space-y-6">
            @csrf

            <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <dl class="grid gap-4 rounded-md bg-gray-50 p-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-500">Customer</dt><dd class="font-medium text-gray-900">{{ $membership->customer->name }}</dd></div>
                    <div><dt class="text-gray-500">Plan</dt><dd class="font-medium text-gray-900">{{ $membership->plan->name }}</dd></div>
                    <div><dt class="text-gray-500">Ends</dt><dd class="font-medium text-gray-900">{{ $membership->ends_on->format('d M Y') }}</dd></div>
                </dl>

                <p class="text-sm text-gray-600">
                    While frozen the member cannot be checked in. The end date moves back by the same number of days, so nothing is lost.
                    This membership has <strong>{{ $daysLeft }}</strong> freeze {{ str('day')->plural($daysLeft) }} left.
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="starts_on" value="Freeze from" />
                        <input id="starts_on" name="starts_on" type="date" required min="{{ $startMin }}" max="{{ $membership->ends_on->toDateString() }}" value="{{ old('starts_on', $startMin) }}" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('starts_on')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="days" value="Number of days" />
                        <input id="days" name="days" type="number" required min="{{ $min }}" max="{{ min($perFreeze, max($daysLeft, $min)) }}" value="{{ old('days', 7) }}" class="{{ $input }}">
                        <p class="mt-1 text-xs text-gray-500">{{ $min }} to {{ $perFreeze }} days at a time.</p>
                        <x-input-error :messages="$errors->get('days')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="reason" value="Reason (optional)" />
                    <input id="reason" name="reason" type="text" maxlength="255" value="{{ old('reason') }}" placeholder="Travel, injury, exams…" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('reason')" class="mt-2" />
                </div>
            </div>

            <div class="flex items-center gap-3">
                <x-primary-button>Freeze membership</x-primary-button>
                <a href="{{ route('admin.memberships.index', ['search' => $membership->customer->email]) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
            </div>
        </form>

        @if ($membership->freezes->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-4 font-semibold text-gray-800">Freezes on this membership</h2>
                <x-input-error :messages="$errors->get('freeze')" class="px-5 pt-3" />
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($membership->freezes as $freeze)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                            <span class="text-gray-900">{{ $freeze->starts_on->format('d M') }} – {{ $freeze->ends_on->format('d M Y') }} <span class="text-gray-500">({{ $freeze->days }} {{ str('day')->plural($freeze->days) }})</span></span>
                            <span class="text-gray-500">{{ $freeze->reason }}</span>
                            @if ($freeze->isReleasable())
                                <form method="POST" action="{{ route('admin.memberships.freeze.destroy', [$membership, $freeze]) }}" onsubmit="return confirm('{{ $freeze->isRunning() ? 'End this freeze today? The unused days come off the end date.' : 'Cancel this freeze?' }}')">
                                    @csrf @method('DELETE')
                                    <button class="text-amber-600 hover:underline">{{ $freeze->isRunning() ? 'End freeze now' : 'Cancel freeze' }}</button>
                                </form>
                            @else
                                <span class="text-xs text-gray-500">finished</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
