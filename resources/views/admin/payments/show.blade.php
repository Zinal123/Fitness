<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Receipt</h1>
    </x-slot>

    <div class="no-print mx-auto mb-4 max-w-2xl">
        <a href="{{ route('admin.payments.index') }}" class="text-sm text-gray-600 hover:underline">&larr; All payments</a>
    </div>

    @if ($payment->isPaid())
        @include('partials.receipt', ['payment' => $payment])
    @else
        <div class="mx-auto max-w-2xl rounded-lg bg-white p-8 shadow-sm">
            <p class="font-semibold text-gray-900">No receipt: this payment {{ $payment->status === 'failed' ? 'did not go through' : 'is not complete' }}.</p>
            <dl class="mt-4 space-y-1 text-sm text-gray-600">
                <div>{{ $payment->customer->name }} &middot; {{ $payment->formatted_amount }} &middot; {{ $payment->description }}</div>
                @if ($payment->failure_reason)<div>Reason given: {{ $payment->failure_reason }}</div>@endif
            </dl>
        </div>
    @endif

    @if ($payment->isPaid())
        <div class="no-print mx-auto mt-6 max-w-2xl space-y-6">
            @if ($payment->refunds->isNotEmpty())
                <section class="rounded-lg bg-white p-6 shadow-sm">
                    <h2 class="font-semibold text-gray-800">Refunds</h2>
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        @foreach ($payment->refunds as $refund)
                            <li class="py-2">
                                <p class="flex justify-between gap-4">
                                    <span class="font-medium text-gray-900">{{ $refund->refunded_at->format('d M Y, h:i A') }}</span>
                                    <span class="font-semibold text-red-700">&minus;{{ \App\Support\Money::format($refund->amount) }}</span>
                                </p>
                                <p class="text-gray-600">{{ $refund->reason }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ $refund->method_label }}
                                    @if ($refund->staff) &middot; by {{ $refund->staff->name }} @endif
                                    @if ($refund->gateway_refund_id) &middot; Razorpay ref {{ $refund->gateway_refund_id }} ({{ $refund->gateway_status }}) @endif
                                    @if ($refund->membership_cancelled) &middot; membership cancelled @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @can('refund', $payment)
                @if ($payment->refundable_amount > 0)
                    <section class="rounded-lg bg-white p-6 shadow-sm">
                        <h2 class="font-semibold text-gray-800">Refund this payment</h2>
                        <p class="mt-1 text-sm text-gray-600">
                            Up to {{ \App\Support\Money::format($payment->refundable_amount) }} can still be paid back.
                            @if ($payment->isOnline())
                                Razorpay sends it back to the customer's own card, UPI or bank account.
                            @else
                                Pay the customer back first, then record it here.
                            @endif
                        </p>

                        @error('refund')<p class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

                        <form method="POST" action="{{ route('admin.payments.refunds.store', $payment) }}" class="mt-4 grid gap-4 sm:grid-cols-2"
                              onsubmit="return confirm('Refund this amount to {{ addslashes($payment->customer->name) }}? This cannot be undone.')">
                            @csrf
                            <div>
                                <x-input-label for="amount" value="Amount to refund (₹)" />
                                <x-text-input id="amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $payment->refundable_amount }}" class="mt-1 block w-full" :value="old('amount', $payment->refundable_amount)" required />
                                <x-input-error :messages="$errors->get('amount')" class="mt-1" />
                            </div>

                            @unless ($payment->isOnline())
                                <div>
                                    <x-input-label for="method" value="Paid back by" />
                                    <select id="method" name="method" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        <option value="">Choose…</option>
                                        @foreach (\App\Models\Membership::PAYMENT_METHODS as $value => $label)
                                            <option value="{{ $value }}" @selected(old('method', $payment->method) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('method')" class="mt-1" />
                                </div>
                            @endunless

                            <div class="sm:col-span-2">
                                <x-input-label for="reason" value="Reason" />
                                <x-text-input id="reason" name="reason" type="text" maxlength="255" class="mt-1 block w-full" :value="old('reason')" required />
                                <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                            </div>

                            @if ($payment->membership && $payment->membership->cancelled_at === null)
                                <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                                    <input type="checkbox" name="cancel_membership" value="1" @checked(old('cancel_membership')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    Also cancel this membership ({{ $payment->membership->starts_on->format('d M Y') }} to {{ $payment->membership->ends_on->format('d M Y') }})
                                </label>
                            @endif

                            <div class="sm:col-span-2">
                                <x-danger-button>Refund</x-danger-button>
                            </div>
                        </form>
                    </section>
                @endif
            @endcan
        </div>
    @endif
</x-app-layout>
