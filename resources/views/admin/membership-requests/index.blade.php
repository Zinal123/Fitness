@php
    use App\Support\Money;

    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'approved' => 'bg-green-100 text-green-700',
        'declined' => 'bg-red-100 text-red-700',
        'withdrawn' => 'bg-gray-100 text-gray-600',
        default => 'bg-amber-100 text-amber-800',
    };
    $needs = ['pause' => 'memberships.freeze', 'cancel' => 'memberships.edit', 'refund' => 'payments.refund'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Membership requests</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex gap-2" aria-label="Which requests">
                @foreach (['waiting' => "Waiting ({$waiting})", 'done' => 'Answered'] as $key => $label)
                    <a href="{{ route('admin.membership-requests.index', array_filter(['tab' => $key, 'type' => request('type')])) }}"
                       class="rounded-md px-3 py-1.5 text-sm {{ $tab === $key ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('admin.membership-requests.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <select name="type" class="rounded-md border-gray-300 text-sm shadow-sm" aria-label="Type" onchange="this.form.submit()">
                    <option value="">All types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @forelse ($requests as $item)
            <article class="rounded-lg bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($item->status) }}">{{ $item->status === 'pending' ? 'Waiting' : $item->status_label }}</span>
                        <span class="font-semibold text-gray-900">{{ $item->type_label }}</span>
                    </div>
                    <span class="text-xs text-gray-500">sent {{ $item->created_at->format('d M Y H:i') }}</span>
                </div>

                <p class="mt-2 text-sm text-gray-700">
                    <span class="font-medium">{{ $item->customer?->name }}</span> ({{ $item->customer?->email }}@if ($item->customer?->phone), {{ $item->customer->phone }}@endif)
                    @can('memberships.view')<a class="ms-2 text-indigo-600 hover:underline" href="{{ route('admin.memberships.index', ['search' => $item->customer?->email]) }}">Their memberships</a>@endcan
                </p>

                <dl class="mt-2 text-sm text-gray-700">
                    @if ($item->membership)
                        <div>Membership: {{ $item->membership->plan->name }}, {{ $item->membership->starts_on->format('d M Y') }} to {{ $item->membership->ends_on->format('d M Y') }} ({{ $item->membership->status }}), paid {{ Money::format($item->membership->amount_paid) }}</div>
                    @endif
                    @if ($item->type === 'pause')
                        <div>Asks for: <strong>{{ $item->days }} days from {{ $item->starts_on?->format('d M Y') }}</strong></div>
                        @if ($item->membership)
                            <div class="text-xs text-gray-500">Paused {{ $item->membership->frozenDaysTotal() }} of {{ config('gym.freeze.max_days_total') }} days so far on this membership.</div>
                        @endif
                    @endif
                    @if ($item->type === 'refund')
                        @if ($item->payment)
                            <div>Payment: {{ Money::format($item->payment->amount) }} on {{ $item->payment->paid_at?->format('d M Y') }} ({{ $item->payment->method_label }}), {{ Money::format($item->payment->refundable_amount) }} can still be refunded
                                @can('payments.view')<a class="ms-1 text-indigo-600 hover:underline" href="{{ route('admin.payments.show', $item->payment) }}">Open</a>@endcan
                            </div>
                        @endif
                        <div>Asks for: <strong>{{ $item->amount !== null ? Money::format($item->amount) : 'all that can be refunded' }}</strong></div>
                    @endif
                </dl>

                <p class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-800">{{ $item->reason }}</p>

                @if (! $item->isPending())
                    <p class="mt-2 text-xs text-gray-600">
                        @if ($item->status === 'processing')Being processed right now.
                        @elseif ($item->status === 'withdrawn')Withdrawn by the member.
                        @else{{ ucfirst($item->status) }} {{ $item->decided_at?->format('d M Y H:i') }} by {{ $item->decider?->name ?? 'a former staff member' }}.
                        @endif
                        @if ($item->refund) Refunded {{ Money::format($item->refund->amount) }}.@endif
                        @if ($item->staff_note) Note: {{ $item->staff_note }}@endif
                    </p>
                @else
                    @can('membership_requests.decide')
                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            @if (auth()->user()->can($needs[$item->type]))
                                <form method="POST" action="{{ route('admin.membership-requests.approve', $item) }}" class="space-y-2 rounded-md border border-green-200 p-3" onsubmit="return confirm('Approve and carry this out now?')">
                                    @csrf
                                    <p class="text-xs font-semibold uppercase tracking-wider text-green-700">Approve</p>
                                    @if ($item->type === 'pause')
                                        <label class="block text-xs text-gray-600">From <input type="date" name="starts_on" value="{{ max($item->starts_on?->toDateString(), now()->toDateString()) }}" required class="{{ $input }}"></label>
                                        <label class="block text-xs text-gray-600">Days <input type="number" name="days" min="1" max="365" value="{{ $item->days }}" required class="{{ $input }}"></label>
                                    @elseif ($item->type === 'refund' && $item->payment)
                                        <label class="block text-xs text-gray-600">Amount to refund <input type="number" step="0.01" min="0.01" name="amount" value="{{ number_format((float) ($item->amount ?? $item->payment->refundable_amount), 2, '.', '') }}" required class="{{ $input }}"></label>
                                        @if (! $item->payment->isOnline())
                                            <label class="block text-xs text-gray-600">Paid back by
                                                <select name="method" required class="{{ $input }}">
                                                    <option value="">Choose…</option>
                                                    @foreach (\App\Models\Membership::PAYMENT_METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                                </select>
                                            </label>
                                        @else
                                            <p class="text-xs text-gray-600">This was paid online: Razorpay sends the money back as soon as you approve.</p>
                                        @endif
                                        @if ($item->payment->membership_id)
                                            <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="cancel_membership" value="1" class="rounded border-gray-300"> Also cancel the membership it paid for</label>
                                        @endif
                                    @elseif ($item->type === 'cancel')
                                        <p class="text-xs text-gray-600">The membership ends now. No money is refunded by this.</p>
                                    @endif
                                    <label class="block text-xs text-gray-600">Note to the member (optional) <input name="note" maxlength="500" class="{{ $input }}"></label>
                                    <button class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-500">Approve</button>
                                </form>
                            @else
                                <p class="rounded-md border border-gray-200 p-3 text-xs text-gray-600">Approving this needs the permission <code>{{ $needs[$item->type] }}</code>.</p>
                            @endif

                            <form method="POST" action="{{ route('admin.membership-requests.decline', $item) }}" class="space-y-2 rounded-md border border-red-200 p-3">
                                @csrf
                                <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Decline</p>
                                <label class="block text-xs text-gray-600">Why (the member sees this) <textarea name="note" rows="2" required minlength="3" maxlength="500" class="{{ $input }}"></textarea></label>
                                <button class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Decline</button>
                            </form>
                        </div>
                    @endcan
                @endif
            </article>
        @empty
            <div class="rounded-lg bg-white p-10 text-center text-sm text-gray-500 shadow-sm">{{ $tab === 'waiting' ? 'Nothing is waiting.' : 'Nothing answered yet.' }}</div>
        @endforelse

        @if ($requests->hasPages())
            <div>{{ $requests->links() }}</div>
        @endif
    </div>
</x-app-layout>
