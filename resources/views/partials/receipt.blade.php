{{-- A printable receipt. Needs $payment loaded with customer (and optionally receiver). --}}
@php
    use App\Support\Money;
    $biz = config('gym.business');
@endphp

<style>
    @media print {
        aside, header, .no-print { display: none !important; }
        body { background: #fff !important; }
        main { padding: 0 !important; }
        .receipt { box-shadow: none !important; border: 0 !important; }
    }
</style>

<article class="receipt mx-auto max-w-2xl rounded-lg bg-white p-8 shadow-sm">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 pb-6">
        <div>
            <h2 class="text-xl font-bold text-gray-900">{{ $biz['name'] }}</h2>
            @if (filled($biz['address']))<p class="mt-1 whitespace-pre-line text-sm text-gray-600">{{ $biz['address'] }}</p>@endif
            @if (filled($biz['phone']))<p class="text-sm text-gray-600">{{ $biz['phone'] }}</p>@endif
            @if (filled($biz['email']))<p class="text-sm text-gray-600">{{ $biz['email'] }}</p>@endif
            @if (filled($biz['gstin']))<p class="mt-1 text-sm text-gray-600">GSTIN: {{ $biz['gstin'] }}</p>@endif
        </div>
        <div class="text-right">
            <p class="text-sm font-semibold uppercase tracking-wider text-gray-500">Payment receipt</p>
            <p class="mt-1 text-lg font-bold text-gray-900">{{ $payment->receipt_number ?? '—' }}</p>
            <p class="text-sm text-gray-600">{{ ($payment->paid_at ?? $payment->created_at)->format('d M Y, h:i A') }}</p>
        </div>
    </header>

    <section class="grid gap-6 py-6 text-sm sm:grid-cols-2">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Received from</p>
            <p class="mt-1 font-medium text-gray-900">{{ $payment->customer->name }}</p>
            <p class="text-gray-600">{{ $payment->customer->email }}</p>
            @if (filled($payment->customer->phone))<p class="text-gray-600">{{ $payment->customer->phone }}</p>@endif
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Payment</p>
            <p class="mt-1 font-medium text-gray-900">{{ $payment->method_label }}</p>
            @if (filled($payment->gateway_payment_id))<p class="break-all text-gray-600">Ref: {{ $payment->gateway_payment_id }}</p>@endif
            @if ($payment->receiver)<p class="text-gray-600">Received by {{ $payment->receiver->name }}</p>@endif
        </div>
    </section>

    <table class="w-full text-sm">
        <thead>
            <tr class="border-y border-gray-200 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                <th class="py-2">Description</th>
                <th class="py-2 text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr class="border-b border-gray-100">
                <td class="py-3 text-gray-800">{{ $payment->description }}</td>
                <td class="py-3 text-right text-gray-800">{{ Money::format($payment->amount) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td class="pt-4 text-right font-semibold text-gray-900">Total received</td>
                <td class="pt-4 text-right text-lg font-bold text-gray-900">{{ Money::format($payment->amount) }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($payment->refunds->isNotEmpty())
        <section class="mt-6 rounded-md border border-red-100 bg-red-50 p-4 text-sm">
            <p class="font-semibold text-red-800">{{ $payment->refund_state === 'full' ? 'Refunded in full' : 'Partly refunded' }}</p>
            <ul class="mt-2 space-y-1 text-red-900">
                @foreach ($payment->refunds as $refund)
                    <li class="flex justify-between gap-4">
                        <span>{{ $refund->refunded_at->format('d M Y') }}: {{ $refund->reason }}@if ($refund->gateway_status === 'pending') <span class="text-xs">(on its way to the customer)</span>@endif</span>
                        <span class="whitespace-nowrap font-medium">&minus;{{ Money::format($refund->amount) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 flex justify-between border-t border-red-200 pt-2 font-semibold text-red-900">
                <span>Net received</span>
                <span>{{ Money::format($payment->amount - $payment->refunded_amount) }}</span>
            </p>
        </section>
    @endif

    <p class="mt-8 border-t border-gray-100 pt-4 text-xs text-gray-500">This is a computer-generated receipt and needs no signature.</p>

    <div class="no-print mt-6">
        <button type="button" onclick="window.print()" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">Print / Save as PDF</button>
    </div>
</article>
