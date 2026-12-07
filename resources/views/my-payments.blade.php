@php
    use App\Support\Money;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My payments</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl">
        <section class="rounded-lg bg-white shadow-sm">
            @if ($payments->isEmpty())
                <p class="p-10 text-center text-gray-500">No payments yet. Your receipts will appear here.</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($payments as $payment)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <div>
                                <p class="font-medium text-gray-900">{{ $payment->description }}</p>
                                <p class="text-xs text-gray-500">{{ $payment->receipt_number }} &middot; {{ $payment->paid_at->format('d M Y') }} &middot; {{ $payment->method_label }}</p>
                            </div>
                            <div class="flex items-center gap-4">
                                @if ($payment->refund_state)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ $payment->refund_state === 'full' ? 'Refunded' : 'Part refunded' }}</span>
                                @endif
                                <span class="font-semibold text-gray-900">{{ Money::format($payment->amount) }}</span>
                                <a href="{{ route('my-payments.show', $payment) }}" class="text-indigo-600 hover:underline">Receipt</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
