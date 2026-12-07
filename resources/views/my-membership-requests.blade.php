@php
    use App\Support\Money;

    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'approved' => 'bg-green-100 text-green-700',
        'declined' => 'bg-red-100 text-red-700',
        'withdrawn' => 'bg-gray-100 text-gray-600',
        default => 'bg-amber-100 text-amber-800',
    };
    $was = fn (string $type) => old('type') === $type;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Pause, cancel or refund</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="flex flex-wrap items-center justify-between gap-2 text-sm text-gray-600">
            <span>You ask here and the gym decides. <strong>Nothing changes until it is approved.</strong></span>
            <a href="{{ route('my-membership') }}" class="text-indigo-600 hover:underline">&larr; My membership</a>
        </p>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($canAsk)
            @if ($memberships->isNotEmpty())
                {{-- pause --}}
                <details class="rounded-lg bg-white p-5 shadow-sm" @if ($was('pause')) open @endif>
                    <summary class="cursor-pointer font-semibold text-gray-800">Pause my membership</summary>
                    <p class="mt-2 text-xs text-gray-500">While it is paused you cannot train, and your end date moves back by the same number of days. A membership can be paused for {{ $freezeDaysTotal }} days in total.</p>
                    <form method="POST" action="{{ route('my-membership.requests.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="type" value="pause">
                        <div>
                            <x-input-label for="pause_membership" value="Membership" />
                            <select id="pause_membership" name="membership_id" class="{{ $input }}">
                                @foreach ($memberships as $m)
                                    <option value="{{ $m->id }}">{{ $m->plan->name }} ({{ $m->starts_on->format('d M') }} to {{ $m->ends_on->format('d M Y') }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label for="starts_on" value="From" />
                                <input id="starts_on" name="starts_on" type="date" min="{{ now()->toDateString() }}" value="{{ old('starts_on', now()->toDateString()) }}" required class="{{ $input }}">
                            </div>
                            <div>
                                <x-input-label for="days" value="For how many days" />
                                <input id="days" name="days" type="number" min="1" max="365" value="{{ old('days') }}" required class="{{ $input }}">
                            </div>
                        </div>
                        <div>
                            <x-input-label for="pause_reason" value="Why" />
                            <textarea id="pause_reason" name="reason" rows="2" maxlength="500" required class="{{ $input }}">{{ $was('pause') ? old('reason') : '' }}</textarea>
                        </div>
                        <x-primary-button>Ask to pause</x-primary-button>
                    </form>
                </details>

                {{-- cancel --}}
                <details class="rounded-lg bg-white p-5 shadow-sm" @if ($was('cancel')) open @endif>
                    <summary class="cursor-pointer font-semibold text-gray-800">Cancel my membership</summary>
                    <p class="mt-2 text-xs text-gray-500">Cancelling ends the membership once the gym approves it. It does not refund anything by itself: ask for a refund below if you want one.</p>
                    <form method="POST" action="{{ route('my-membership.requests.store') }}" class="mt-4 space-y-3" onsubmit="return confirm('Send a request to cancel this membership?')">
                        @csrf
                        <input type="hidden" name="type" value="cancel">
                        <div>
                            <x-input-label for="cancel_membership_id" value="Membership" />
                            <select id="cancel_membership_id" name="membership_id" class="{{ $input }}">
                                @foreach ($memberships as $m)
                                    <option value="{{ $m->id }}">{{ $m->plan->name }} ({{ $m->starts_on->format('d M') }} to {{ $m->ends_on->format('d M Y') }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="cancel_reason" value="Why" />
                            <textarea id="cancel_reason" name="reason" rows="2" maxlength="500" required class="{{ $input }}">{{ $was('cancel') ? old('reason') : '' }}</textarea>
                        </div>
                        <x-primary-button>Ask to cancel</x-primary-button>
                    </form>
                </details>
            @endif

            @if ($payments->isNotEmpty())
                {{-- refund --}}
                <details class="rounded-lg bg-white p-5 shadow-sm" @if ($was('refund')) open @endif>
                    <summary class="cursor-pointer font-semibold text-gray-800">Ask for a refund</summary>
                    <p class="mt-2 text-xs text-gray-500">The gym decides whether and how much to refund. An online payment goes back to the card, UPI or bank you paid from.</p>
                    <form method="POST" action="{{ route('my-membership.requests.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="type" value="refund">
                        <div>
                            <x-input-label for="payment_id" value="Payment" />
                            <select id="payment_id" name="payment_id" class="{{ $input }}">
                                @foreach ($payments as $p)
                                    <option value="{{ $p->id }}" @selected((int) old('payment_id') === $p->id)>{{ $p->paid_at?->format('d M Y') }} &middot; {{ $p->plan?->name ?? $p->description }} &middot; up to {{ Money::format($p->refundable_amount) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="amount" value="Amount (leave empty to ask for all that can be refunded)" />
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" class="{{ $input }}">
                        </div>
                        <div>
                            <x-input-label for="refund_reason" value="Why" />
                            <textarea id="refund_reason" name="reason" rows="2" maxlength="500" required class="{{ $input }}">{{ $was('refund') ? old('reason') : '' }}</textarea>
                        </div>
                        <x-primary-button>Ask for a refund</x-primary-button>
                    </form>
                </details>
            @endif

            @if ($memberships->isEmpty() && $payments->isEmpty())
                <p class="rounded-lg bg-white p-6 text-center text-sm text-gray-500 shadow-sm">There is nothing to pause, cancel or refund right now.</p>
            @endif
        @endif

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">My requests</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($mine as $item)
                    <li class="px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($item->status) }}">{{ $item->status_label }}</span>
                                <span class="font-medium text-gray-900">{{ $item->type_label }}</span>
                                <span class="text-xs text-gray-500">sent {{ $item->created_at->format('d M Y') }}</span>
                            </div>
                            @if ($item->isPending() && $canAsk)
                                <form method="POST" action="{{ route('my-membership.requests.withdraw', $item) }}" onsubmit="return confirm('Withdraw this request?')">
                                    @csrf
                                    <button class="text-xs text-red-600 hover:underline">Withdraw</button>
                                </form>
                            @endif
                        </div>
                        <p class="mt-1 text-gray-600">
                            @if ($item->type === 'pause'){{ $item->days }} days from {{ $item->starts_on?->format('d M Y') }}@if ($item->membership) &middot; {{ $item->membership->plan->name }}@endif
                            @elseif ($item->type === 'cancel'){{ $item->membership?->plan->name ?? 'Membership' }}
                            @else{{ $item->amount !== null ? Money::format($item->amount) : 'All that can be refunded' }}@if ($item->payment) of the payment of {{ $item->payment->paid_at?->format('d M Y') }}@endif
                            @endif
                        </p>
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $item->reason }}</p>
                        @if ($item->refund)<p class="mt-1 text-xs text-green-700">Refunded {{ Money::format($item->refund->amount) }}.</p>@endif
                        @if ($item->staff_note)<p class="mt-1 text-xs text-gray-600">The gym: {{ $item->staff_note }}</p>@endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-gray-500">You have not asked for anything.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-app-layout>
