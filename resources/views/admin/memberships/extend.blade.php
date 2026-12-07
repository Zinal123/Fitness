@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $current = $membership->ends_on;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Extend membership</h1>
    </x-slot>

    <form method="POST" action="{{ route('admin.memberships.extend.store', $membership) }}" class="max-w-2xl space-y-6">
        @csrf

        <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <dl class="grid gap-4 rounded-md bg-gray-50 p-4 text-sm sm:grid-cols-3">
                <div><dt class="text-gray-500">Customer</dt><dd class="font-medium text-gray-900">{{ $membership->customer->name }}</dd></div>
                <div><dt class="text-gray-500">Plan</dt><dd class="font-medium text-gray-900">{{ $membership->plan->name }}</dd></div>
                <div><dt class="text-gray-500">Now ends</dt><dd class="font-medium text-gray-900">{{ $current->format('d M Y') }}</dd></div>
            </dl>

            <p class="text-sm text-gray-600">
                Memberships end by themselves on their last day. Use this to give someone extra days (a gift, a missed week, a mistake on our side).
                The reason is kept in the audit log.
                @if ($membership->status === 'expired')
                    This membership has already ended; pick a day from today onwards to bring it back.
                @endif
            </p>

            <div>
                <x-input-label for="ends_on" value="New last day" />
                <input id="ends_on" name="ends_on" type="date" required min="{{ $current->copy()->addDay()->toDateString() }}" max="{{ $current->copy()->addDays(365)->toDateString() }}"
                       value="{{ old('ends_on', max($current->copy()->addDays(7), now()->startOfDay())->toDateString()) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('ends_on')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="reason" value="Reason" />
                <input id="reason" name="reason" type="text" required minlength="3" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. Gym was closed for repairs" class="{{ $input }}">
                <x-input-error :messages="$errors->get('reason')" class="mt-2" />
            </div>
        </div>

        <div class="flex items-center gap-3">
            <x-primary-button>Extend membership</x-primary-button>
            <a href="{{ route('admin.memberships.index', ['search' => $membership->customer->email]) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
