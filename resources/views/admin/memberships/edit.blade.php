@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Edit membership</h1>
    </x-slot>

    <form method="POST" action="{{ route('admin.memberships.update', $membership) }}" class="max-w-2xl space-y-6">
        @csrf @method('PUT')

        <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <dl class="grid gap-4 rounded-md bg-gray-50 p-4 text-sm sm:grid-cols-3">
                <div><dt class="text-gray-500">Customer</dt><dd class="font-medium text-gray-900">{{ $membership->customer->name }}</dd></div>
                <div><dt class="text-gray-500">Plan</dt><dd class="font-medium text-gray-900">{{ $membership->plan->name }}</dd></div>
                <div><dt class="text-gray-500">Status</dt><dd><x-membership-status :status="$membership->status" /></dd></div>
            </dl>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="starts_on" value="Start date" />
                    <input id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', $membership->starts_on->toDateString()) }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('starts_on')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="ends_on" value="End date (last day)" />
                    <input id="ends_on" name="ends_on" type="date" required value="{{ old('ends_on', $membership->ends_on->toDateString()) }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('ends_on')" class="mt-2" />
                </div>
            </div>

            @if ($membership->isPaidOnline())
                <p class="rounded-md bg-sky-50 p-3 text-sm text-sky-900">
                    Paid online: {{ \App\Support\Money::format($membership->amount_paid) }} through the payment gateway. The amount and method cannot be edited here.
                </p>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="amount_paid" :value="'Amount received ('.config('gym.currency').')'" />
                        <input id="amount_paid" name="amount_paid" type="number" step="0.01" min="0" required value="{{ old('amount_paid', (float) $membership->amount_paid) }}" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('amount_paid')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="payment_method" value="Payment method" />
                        <select id="payment_method" name="payment_method" required class="{{ $input }}">
                            @foreach (\App\Models\Membership::PAYMENT_METHODS as $value => $label)
                                <option value="{{ $value }}" @selected(old('payment_method', $membership->payment_method) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('payment_method')" class="mt-2" />
                    </div>
                </div>
            @endif

            <div>
                <input type="hidden" name="auto_renew" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="auto_renew" value="1" @checked(old('auto_renew', $membership->auto_renew)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Auto-renew (email the member a ready-to-pay renewal link instead of the plain reminder)
                </label>
                <x-input-error :messages="$errors->get('auto_renew')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="notes" value="Notes" />
                <input id="notes" name="notes" type="text" maxlength="500" value="{{ old('notes', $membership->notes) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
            </div>

            <p class="text-xs text-gray-500">
                Sold {{ $membership->created_at->format('d M Y') }}@if ($membership->seller) by {{ $membership->seller->name }}@endif.
                @if ($membership->cancelled_at) Cancelled {{ $membership->cancelled_at->format('d M Y') }}. @endif
            </p>
        </div>

        <div class="flex items-center gap-3">
            <x-primary-button>Save changes</x-primary-button>
            <a href="{{ route('admin.memberships.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
