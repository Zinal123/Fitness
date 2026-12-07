@php
    use App\Models\Payment;
    use App\Support\Money;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Payments</h1>
    </x-slot>

    <div class="space-y-6">
        {{-- What the current filters add up to --}}
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                <span class="block text-2xl font-bold text-green-600">{{ Money::format($total) }}</span>
                <span class="text-sm text-gray-600">Received ({{ $count }} {{ str('payment')->plural($count) }})</span>
                @if ($refunded > 0)
                    <span class="mt-1 block text-xs text-red-700">{{ Money::format($refunded) }} refunded &middot; {{ Money::format($total - $refunded) }} kept</span>
                @endif
            </div>
            <div class="rounded-lg border border-gray-200 bg-white px-4 py-3 sm:col-span-2">
                <span class="text-sm text-gray-600">By method</span>
                <div class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                    @forelse ($byMethod as $method => $sum)
                        <span><span class="font-semibold text-gray-900">{{ Money::format($sum) }}</span> <span class="text-gray-500">{{ Payment::METHODS[$method] ?? $method }}</span></span>
                    @empty
                        <span class="text-gray-500">Nothing yet.</span>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="rounded-lg bg-white shadow-sm">
            <form method="GET" action="{{ route('admin.payments.index') }}" class="flex flex-col gap-3 border-b border-gray-100 p-4 lg:flex-row lg:items-center">
                <input aria-label="Customer name, email, phone or receipt no." type="search" name="search" value="{{ request('search') }}" placeholder="Customer name, email, phone or receipt no."
                       class="w-full lg:max-w-xs rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                <select aria-label="Payment method" name="method" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Any method</option>
                    @foreach (Payment::METHODS as $value => $label)
                        <option value="{{ $value }}" @selected(request('method') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select aria-label="Payment status" name="status" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Paid and failed</option>
                    <option value="paid" @selected(request('status') === 'paid')>Paid</option>
                    <option value="failed" @selected(request('status') === 'failed')>Failed (online)</option>
                </select>

                <label class="flex items-center gap-2 text-sm text-gray-600">From
                    <input type="date" name="from" value="{{ request('from') }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-600">To
                    <input type="date" name="to" value="{{ request('to') }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>

                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    @if (request()->hasAny(['search', 'method', 'status', 'from', 'to']))
                        <a href="{{ route('admin.payments.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                    @endif
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Receipt</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">For</th>
                            <th class="px-4 py-3">Method</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-4 py-3 text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($payments as $payment)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <p class="font-medium text-gray-900">{{ $payment->receipt_number ?? '—' }}</p>
                                    <p class="text-xs text-gray-500">{{ ($payment->paid_at ?? $payment->created_at)->format('d M Y, h:i A') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-900">{{ $payment->customer->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $payment->customer->email }}</p>
                                </td>
                                <td class="px-4 py-3 text-gray-700">{{ $payment->description }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                                    {{ $payment->method_label }}
                                    @if ($payment->status === 'failed')
                                        <span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Failed</span>
                                    @endif
                                    @if ($payment->refund_state)
                                        <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ $payment->refund_state === 'full' ? 'Refunded' : 'Part refunded' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap font-medium {{ $payment->status === 'failed' ? 'text-gray-500 line-through' : 'text-gray-900' }}">{{ $payment->formatted_amount }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.payments.show', $payment) }}" class="text-indigo-600 hover:underline">{{ $payment->isPaid() ? 'Receipt' : 'Details' }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No payments found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($payments->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $payments->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
