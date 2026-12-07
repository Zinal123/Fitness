@php
    $phone = preg_replace('/[^0-9+]/', '', (string) $user->phone);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Pay for your membership</h1>
    </x-slot>

    <div class="mx-auto max-w-lg space-y-6">
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <p class="text-sm text-gray-500">You are paying for</p>
            <h2 class="mt-1 text-xl font-bold text-gray-900">{{ $payment->description }}</h2>
            <p class="mt-1 text-sm text-gray-600">Starts {{ $payment->starts_on->format('l, d M Y') }}</p>
            @if ((float) $payment->discount_amount > 0)
                <p class="mt-4 text-sm text-gray-600">
                    Price {{ \App\Support\Money::format((float) $payment->amount + (float) $payment->discount_amount) }}
                    &minus; {{ \App\Support\Money::format($payment->discount_amount) }}
                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">{{ $payment->promoCode?->code }}</span>
                </p>
            @endif
            <p class="mt-2 text-3xl font-bold text-gray-900">{{ $payment->formatted_amount }}</p>

            <p id="pay-message" class="mt-4 hidden rounded-md bg-amber-50 p-3 text-sm text-amber-900" role="alert"></p>

            <div class="mt-6 flex items-center gap-4">
                <button id="pay-button" type="button" class="inline-flex items-center rounded-md bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500">Pay {{ $payment->formatted_amount }}</button>
                <a href="{{ route('my-membership') }}" class="text-sm text-gray-600 hover:underline">Back</a>
            </div>
            <p class="mt-4 text-xs text-gray-500">Payments are handled by Razorpay (UPI, cards, netbanking, wallets). We never see your card details.</p>
        </section>
    </div>

    {{-- Razorpay sends the browser back here with proof of payment; the server checks the signature before anything is activated. --}}
    <form id="verify-form" method="POST" action="{{ route('my-payments.verify', $payment) }}" class="hidden">
        @csrf
        <input type="hidden" name="razorpay_payment_id" id="razorpay_payment_id">
        <input type="hidden" name="razorpay_order_id" id="razorpay_order_id">
        <input type="hidden" name="razorpay_signature" id="razorpay_signature">
    </form>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        (function () {
            var message = document.getElementById('pay-message');
            var button = document.getElementById('pay-button');

            function say(text) { message.textContent = text; message.classList.remove('hidden'); }

            var options = {
                key: @js($keyId),
                amount: @js((int) round(((float) $payment->amount) * 100)),
                currency: 'INR',
                name: @js(config('gym.business.name')),
                description: @js($payment->description),
                order_id: @js($payment->gateway_order_id),
                prefill: { name: @js($user->name), email: @js($user->email), contact: @js($phone) },
                theme: { color: '#4f46e5' },
                handler: function (response) {
                    button.disabled = true;
                    say('Confirming your payment…');
                    document.getElementById('razorpay_payment_id').value = response.razorpay_payment_id;
                    document.getElementById('razorpay_order_id').value = response.razorpay_order_id;
                    document.getElementById('razorpay_signature').value = response.razorpay_signature;
                    document.getElementById('verify-form').submit();
                },
                modal: { ondismiss: function () { say('Payment not completed. No money was taken. Press the button to try again.'); } }
            };

            if (typeof Razorpay === 'undefined') {
                say('The payment window could not load. Check your connection and refresh the page.');
                return;
            }

            var rzp = new Razorpay(options);
            rzp.on('payment.failed', function (response) {
                say((response.error && response.error.description) || 'The payment failed. You can try again.');
            });

            button.addEventListener('click', function () { message.classList.add('hidden'); rzp.open(); });
        })();
    </script>
</x-app-layout>
