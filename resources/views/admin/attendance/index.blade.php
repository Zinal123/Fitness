@php
    $isToday = $date->isToday();
    $overrideFor = session('override_for');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Attendance</h1>
    </x-slot>

    <div class="space-y-6">
        {{-- Numbers --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Inside now</p>
                <p class="mt-1 text-3xl font-bold text-green-600">{{ $inside->count() }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Visits {{ $isToday ? 'today' : 'on '.$date->format('d M') }}</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ $totals['visits'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Different members</p>
                <p class="mt-1 text-3xl font-bold text-indigo-600">{{ $totals['members'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Admitted by override</p>
                <p class="mt-1 text-3xl font-bold {{ $totals['overrides'] ? 'text-amber-600' : 'text-gray-900' }}">{{ $totals['overrides'] }}</p>
            </div>
        </div>

        {{-- Desk: find a member and check them in --}}
        @if ($canCheckIn)
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-800">Check a member in</h2>
                <form method="GET" action="{{ route('admin.attendance.index') }}" class="mt-3 flex gap-2">
                    <input aria-label="Find a member by name, phone number or email" type="search" name="search" value="{{ $search }}" autofocus placeholder="Type a name, phone number or email"
                           class="w-full max-w-md rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <x-primary-button>Find</x-primary-button>
                    @if ($search !== '')
                        <a href="{{ route('admin.attendance.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Clear</a>
                    @endif
                </form>

                @if ($search !== '')
                    <ul class="mt-4 divide-y divide-gray-100 rounded-md border border-gray-100">
                        @forelse ($matches as $customer)
                            @php
                                $membership = $membershipByCustomer->get($customer->id);
                                $problem = $problems->get($customer->id);
                                $here = $insideByCustomer->get($customer->id);
                            @endphp
                            <li class="p-4" x-data="{ override: {{ $overrideFor === $customer->id ? 'true' : 'false' }} }">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <img src="{{ $customer->avatar_url }}" alt="" class="h-10 w-10 rounded-full object-cover">
                                        <div>
                                            <p class="font-medium text-gray-900">{{ $customer->name }}</p>
                                            <p class="text-xs text-gray-500">{{ $customer->phone ?: $customer->email }}</p>
                                        </div>
                                    </div>

                                    <div class="text-sm">
                                        @if ($problem === null && $membership && $membership->status === 'expired')
                                            <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800">
                                                {{ $membership->plan->name }} ended {{ $membership->ends_on->format('d M') }} · grace period until {{ $membership->ends_on->copy()->addDays($membership->plan->grace_days)->format('d M') }}
                                            </span>
                                        @elseif ($problem === null && $membership)
                                            <span class="rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                                {{ $membership->plan->name }} · {{ $membership->days_left }} {{ str('day')->plural($membership->days_left) }} left
                                            </span>
                                            @if ($membership->days_left <= 7)
                                                <span class="ms-1 text-xs font-medium text-amber-600">ending soon</span>
                                            @endif
                                        @else
                                            <span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-medium text-red-700">{{ $problem }}</span>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-2">
                                        @if ($here)
                                            <span class="text-xs text-gray-500">Inside since {{ $here->checked_in_at->format('H:i') }}</span>
                                            @can('attendance.edit')
                                                <form method="POST" action="{{ route('admin.attendance.check-out', $here) }}">
                                                    @csrf @method('PATCH')
                                                    <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Check out</button>
                                                </form>
                                            @endcan
                                        @elseif ($problem === null)
                                            <form method="POST" action="{{ route('admin.attendance.check-in') }}">
                                                @csrf
                                                <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                                                <input type="hidden" name="search" value="{{ $search }}">
                                                <button class="rounded-md bg-green-600 px-4 py-2 text-xs font-semibold text-white hover:bg-green-500">Check in</button>
                                            </form>
                                        @else
                                            @can('attendance.override')
                                                <button type="button" @click="override = ! override" class="rounded-md border border-amber-400 px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50">Admit anyway…</button>
                                            @else
                                                <span class="text-xs text-gray-500">Ask a manager to admit</span>
                                            @endcan
                                        @endif
                                    </div>
                                </div>

                                @if (! $here && $problem !== null)
                                    @can('attendance.override')
                                        <form method="POST" action="{{ route('admin.attendance.check-in') }}" x-show="override" x-cloak class="mt-3 flex flex-wrap items-center gap-2 rounded-md bg-amber-50 p-3">
                                            @csrf
                                            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                                            <input type="hidden" name="override" value="1">
                                            <input type="hidden" name="search" value="{{ $search }}">
                                            <label class="sr-only" for="reason-{{ $customer->id }}">Reason</label>
                                            <input id="reason-{{ $customer->id }}" name="override_reason" type="text" maxlength="200" required placeholder="Reason (e.g. paid at the desk, renewal tomorrow)"
                                                   class="min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            <button class="rounded-md bg-amber-600 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-500">Admit and record reason</button>
                                        </form>
                                    @endcan
                                @endif
                            </li>
                        @empty
                            <li class="p-4 text-sm text-gray-500">No customer matches “{{ $search }}”.</li>
                        @endforelse
                    </ul>
                @endif
            </section>
        @endif

        {{-- Inside now --}}
        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Inside now ({{ $inside->count() }})</h2>
            <ul class="divide-y divide-gray-100">
                @forelse ($inside as $visit)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div class="flex items-center gap-3">
                            <img src="{{ $visit->customer->avatar_url }}" alt="" class="h-8 w-8 rounded-full object-cover">
                            <div>
                                <p class="text-sm font-medium text-gray-900">{{ $visit->customer->name }}</p>
                                <p class="text-xs text-gray-500">In at {{ $visit->checked_in_at->format('H:i') }} · {{ $visit->checked_in_at->diffForHumans(null, true) }}
                                    @if ($visit->over_limit)<span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 font-medium text-red-700">Over the limit</span>@endif</p>
                            </div>
                        </div>
                        @can('attendance.edit')
                            <form method="POST" action="{{ route('admin.attendance.check-out', $visit) }}">
                                @csrf @method('PATCH')
                                <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Check out</button>
                            </form>
                        @endcan
                    </li>
                @empty
                    <li class="px-5 py-6 text-sm text-gray-500">Nobody is checked in right now.</li>
                @endforelse
            </ul>
        </section>

        {{-- A day's visits --}}
        <section class="rounded-lg bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                <h2 class="font-semibold text-gray-800">Visits on {{ $date->format('l, d M Y') }}</h2>
                <form method="GET" action="{{ route('admin.attendance.index') }}" class="flex items-center gap-2">
                    @if ($search !== '') <input type="hidden" name="search" value="{{ $search }}"> @endif
                    <label class="sr-only" for="date">Date</label>
                    <input id="date" type="date" name="date" value="{{ $date->toDateString() }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()"
                           class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    @unless ($isToday)
                        <a href="{{ route('admin.attendance.index') }}" class="text-sm text-indigo-600 hover:underline">Today</a>
                    @endunless
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Member</th>
                            <th class="px-4 py-3">In</th>
                            <th class="px-4 py-3">Out</th>
                            <th class="px-4 py-3">Time</th>
                            <th class="px-4 py-3">Checked in by</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($visits as $visit)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <span class="font-medium text-gray-900">{{ $visit->customer->name }}</span>
                                    @if ($visit->was_override)
                                        <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700" title="{{ $visit->override_reason }}">override</span>
                                        <span class="block text-xs text-gray-500">{{ $visit->override_reason }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $visit->checked_in_at->format('H:i') }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                    @if ($visit->checked_out_at)
                                        {{ $visit->checked_out_at->format('H:i') }}
                                        @if ($visit->checkout_reason_label)<span class="block text-xs text-gray-500">{{ $visit->checkout_reason_label }}</span>@endif
                                    @elseif ($visit->is_inside)
                                        <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">inside</span>
                                    @else
                                        <span class="text-xs text-gray-500">no check-out</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $visit->duration_label ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $visit->staff?->name ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                        @can('attendance.edit')
                                            @if ($visit->checked_out_at === null)
                                                <form method="POST" action="{{ route('admin.attendance.check-out', $visit) }}">
                                                    @csrf @method('PATCH')
                                                    <button class="text-indigo-600 hover:underline">Check out</button>
                                                </form>
                                            @endif
                                        @endcan
                                        @can('attendance.delete')
                                            <form method="POST" action="{{ route('admin.attendance.destroy', $visit) }}" onsubmit="return confirm('Delete this visit record?')">
                                                @csrf @method('DELETE')
                                                <button class="text-red-600 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No visits {{ $isToday ? 'yet today' : 'on this day' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($visits->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $visits->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
