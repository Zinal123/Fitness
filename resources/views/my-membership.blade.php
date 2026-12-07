@php
    use App\Support\Money;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My membership</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @foreach (['payment', 'trial', 'auto_renew'] as $errorKey)
            @if ($errors->has($errorKey))
                <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first($errorKey) }}</div>
            @endif
        @endforeach

        @if ($current)
            @php($status = $current->status)
            <section class="rounded-lg bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-gray-500">Your plan</p>
                        <h2 class="text-2xl font-bold text-gray-900">{{ $current->plan->name }}
                            @if ($current->is_trial)<span class="ms-1 rounded-full bg-sky-100 px-2 py-0.5 align-middle text-xs font-medium text-sky-700">Free trial</span>@endif
                        </h2>
                    </div>
                    <x-membership-status :status="$status" class="text-sm" />
                </div>

                <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-500">Starts</dt><dd class="font-medium text-gray-900">{{ $current->starts_on->format('d M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Ends</dt><dd class="font-medium text-gray-900">{{ $current->ends_on->format('d M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Paid</dt><dd class="font-medium text-gray-900">{{ Money::format($current->amount_paid) }}</dd></div>
                </dl>

                @if ($status === 'active')
                    <div class="mt-6">
                        <div class="flex items-center justify-between text-sm">
                            <span class="{{ $current->days_left <= 7 ? 'font-semibold text-amber-600' : 'text-gray-700' }}">{{ $current->days_left }} {{ str('day')->plural($current->days_left) }} left</span>
                            <span class="text-gray-500">{{ $current->progress_percent }}% used</span>
                        </div>
                        <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-gray-100">
                            <div class="h-full rounded-full {{ $current->days_left <= 7 ? 'bg-amber-500' : 'bg-indigo-600' }}" style="width: {{ $current->progress_percent }}%"></div>
                        </div>
                    </div>
                    @if ($current->days_left <= 7)
                        <p class="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-900">Your membership ends soon. {{ $canPayOnline ? 'Renew below' : 'Visit the front desk to renew' }} so you don't miss a session.</p>
                    @endif
                @elseif ($status === 'frozen')
                    @php($freeze = $current->runningFreeze())
                    <p class="mt-4 rounded-md bg-violet-50 p-3 text-sm text-violet-900">Your membership is paused until {{ $freeze->ends_on->format('d M Y') }}. You can train again from {{ $freeze->ends_on->copy()->addDay()->format('l, d M') }}, and your end date has already been moved back to {{ $current->ends_on->format('d M Y') }}.</p>
                @elseif ($status === 'upcoming')
                    <p class="mt-4 rounded-md bg-sky-50 p-3 text-sm text-sky-900">This membership starts on {{ $current->starts_on->format('l, d M Y') }}.</p>
                @elseif ($status === 'expired')
                    <p class="mt-4 rounded-md bg-gray-50 p-3 text-sm text-gray-700">Your membership ended on {{ $current->ends_on->format('d M Y') }}. {{ $canPayOnline ? 'Pick a plan below to renew.' : 'Visit the front desk to renew.' }}</p>
                @endif

                @if ($canAutoRenew && in_array($status, ['active', 'frozen', 'upcoming'], true))
                    <form method="POST" action="{{ route('my-membership.auto-renew', $current) }}" class="mt-6 rounded-md bg-gray-50 p-3">
                        @csrf @method('PATCH')
                        <input type="hidden" name="auto_renew" value="{{ $current->auto_renew ? 0 : 1 }}">
                        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <p class="text-gray-700">
                                <span class="font-medium">Auto-renew is {{ $current->auto_renew ? 'on' : 'off' }}.</span>
                                @if ($current->auto_renew)
                                    Before it ends we email you a ready-to-pay renewal link. Nothing is charged until you pay.
                                @else
                                    Turn it on to get a ready-to-pay renewal link by email before this ends.
                                @endif
                            </p>
                            <button class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">{{ $current->auto_renew ? 'Turn off' : 'Turn on' }}</button>
                        </div>
                    </form>
                @endif

                @if ($current->plan->feature_list)
                    <ul class="mt-6 grid gap-2 text-sm text-gray-700 sm:grid-cols-2">
                        @foreach ($current->plan->feature_list as $feature)
                            <li class="flex gap-2"><span class="text-green-600">&#10003;</span> {{ $feature }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @else
            <section class="rounded-lg bg-white p-10 text-center shadow-sm">
                <p class="text-lg font-semibold text-gray-800">No membership yet</p>
                <p class="mt-1 text-sm text-gray-500">{{ $canPayOnline ? 'Pick a plan below and pay online to start straight away, or ask at the front desk.' : 'Pick a plan below and ask at the front desk to activate it.' }}</p>
            </section>
        @endif

        {{-- Free trial: for people who never had a membership --}}
        @if ($trialPlans->isNotEmpty())
            <section class="rounded-lg border border-sky-200 bg-sky-50 p-5">
                <h2 class="font-semibold text-sky-900">Try us free</h2>
                <p class="mt-1 text-sm text-sky-900">New here? Start a free trial today. No payment needed, and you can only do this once.</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    @foreach ($trialPlans as $plan)
                        <form method="POST" action="{{ route('my-membership.trial') }}">
                            @csrf
                            <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                            <button class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-500">Start {{ $plan->trial_days }}-day free trial ({{ $plan->name }})</button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Price list: when nothing is running or coming up, or when it is time to renew online --}}
        @if ($plans->isNotEmpty())
            <section>
                <h2 class="mb-3 text-lg font-semibold text-gray-800">Available plans</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($plans as $plan)
                        <div class="rounded-lg border bg-white p-5 shadow-sm {{ $plan->is_featured ? 'border-indigo-500 ring-1 ring-indigo-500' : 'border-gray-200' }}">
                            <h3 class="font-semibold text-gray-900">{{ $plan->name }}
                                @if ($plan->is_featured)<span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Popular</span>@endif
                            </h3>
                            <p class="mt-2"><span class="text-2xl font-bold text-gray-900">{{ $plan->formatted_price }}</span> <span class="text-sm text-gray-500">/ {{ $plan->duration_label }}</span></p>
                            @if ($plan->feature_list)
                                <ul class="mt-3 space-y-1 text-sm text-gray-600">
                                    @foreach ($plan->feature_list as $feature)
                                        <li class="flex gap-2"><span class="text-green-600">&#10003;</span> {{ $feature }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($canPayOnline)
                                <form method="POST" action="{{ route('my-payments.checkout') }}" class="mt-4">
                                    @csrf
                                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                    <label for="promo_code_{{ $plan->id }}" class="block text-xs font-medium text-gray-600">Promo code (optional)</label>
                                    <input id="promo_code_{{ $plan->id }}" name="promo_code" type="text" maxlength="32" autocomplete="off"
                                           value="{{ (int) old('plan_id') === $plan->id ? old('promo_code') : '' }}"
                                           class="mb-3 mt-1 block w-full rounded-md border-gray-300 text-sm uppercase shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <button class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ $current && in_array($current->status, ['active', 'frozen'], true) ? 'Renew' : 'Buy' }} online</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($history->isNotEmpty())
            <p class="text-sm"><a href="{{ route('my-membership.requests') }}" class="text-indigo-600 hover:underline">Pause, cancel or ask for a refund &rarr;</a></p>
        @endif

        @can('my_payments.view')
            <p class="text-sm"><a href="{{ route('my-payments') }}" class="text-indigo-600 hover:underline">My payments and receipts &rarr;</a></p>
        @endcan

        @if ($history->count() > 1 || ($history->count() === 1 && ! $current))
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-4 font-semibold text-gray-800">History</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($history as $m)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                            <span class="font-medium text-gray-900">{{ $m->plan->name }}@if ($m->is_trial) <span class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-700">Trial</span>@endif</span>
                            <span class="text-gray-500">{{ $m->starts_on->format('d M Y') }} – {{ $m->ends_on->format('d M Y') }}</span>
                            <span class="text-gray-600">{{ Money::format($m->amount_paid) }}</span>
                            <x-membership-status :status="$m->status" />
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
