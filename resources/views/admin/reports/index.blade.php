@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $rev = $report['revenue'];
    $mem = $report['memberships'];
    $att = $report['attendance'];
    $cls = $report['classes'];
    $days = $report['days'];
    $per = $report['monthly'] ? 'month' : 'day';
    $range = $from->format('d M Y').' to '.$to->format('d M Y');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Reports</h1>
    </x-slot>

    <div class="space-y-6">
        @include('admin.reports._tabs', ['current' => 'business'])

        {{-- the one filter row; everything below re-renders against this range --}}
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Date range presets">
                @foreach ($presets as $key => $name)
                    <a href="{{ route('admin.reports.index', ['preset' => $key]) }}"
                       class="rounded-full px-3 py-1 text-sm {{ $preset === (string) $key ? 'bg-indigo-600 font-medium text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">{{ $name }}</a>
                @endforeach
            </div>
            <div class="ms-auto flex flex-wrap items-end gap-2">
                <div>
                    <label class="text-xs text-gray-500" for="from">From</label>
                    <input id="from" name="from" type="date" value="{{ $from->toDateString() }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="text-xs text-gray-500" for="to">To</label>
                    <input id="to" name="to" type="date" value="{{ $to->toDateString() }}" class="{{ $input }}">
                </div>
                <x-primary-button>Apply</x-primary-button>
            </div>
        </form>

        <p class="text-sm text-gray-500">Showing {{ $range }} ({{ $days }} {{ str('day')->plural($days) }}). Changes compare with the {{ $days }} days before.</p>

        {{-- headline numbers --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="rounded-lg bg-white p-6 shadow-sm lg:col-span-1">
                <p class="text-sm text-gray-500">Money received</p>
                <p class="mt-1 text-5xl font-bold text-gray-900">{{ \App\Support\Money::format($rev['total']) }}</p>
                @include('admin.reports._delta', ['delta' => $rev['delta'], 'days' => $days])
                <p class="mt-2 text-xs text-gray-500">{{ $rev['count'] }} {{ str('payment')->plural($rev['count']) }}@if ($rev['count']) · average {{ \App\Support\Money::format(round($rev['average'])) }}@endif</p>
                @if ($rev['refunded'] > 0)
                    <p class="mt-1 text-xs text-red-700">{{ \App\Support\Money::format($rev['refunded']) }} refunded in this period &middot; {{ \App\Support\Money::format($rev['net']) }} after refunds</p>
                @endif
            </div>
            <div class="grid gap-4 sm:grid-cols-3 lg:col-span-2">
                <div class="rounded-lg bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Visits</p>
                    <p class="mt-1 text-3xl font-bold text-gray-900">{{ number_format($att['total']) }}</p>
                    @include('admin.reports._delta', ['delta' => $att['delta'], 'days' => $days])
                    <p class="mt-2 text-xs text-gray-500">{{ $att['members'] }} different {{ str('member')->plural($att['members']) }} · {{ $att['perDay'] }} a day</p>
                </div>
                <div class="rounded-lg bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Memberships sold</p>
                    <p class="mt-1 text-3xl font-bold text-gray-900">{{ $mem['sold'] }}</p>
                    @include('admin.reports._delta', ['delta' => $mem['soldDelta'], 'days' => $days])
                </div>
                <div class="rounded-lg bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">New members</p>
                    <p class="mt-1 text-3xl font-bold text-gray-900">{{ $mem['newMembers'] }}</p>
                    @include('admin.reports._delta', ['delta' => $mem['newMembersDelta'], 'days' => $days])
                </div>
            </div>
        </div>

        {{-- money --}}
        <section class="rounded-lg bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold text-gray-800">Money received per {{ $per }}</h2>
                <a href="{{ route('admin.reports.payments-csv', request()->query() ?: ['preset' => '30']) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Download payments (CSV)</a>
            </div>
            @if ($rev['total'] > 0)
                <div class="mt-3"><x-bar-chart :bars="$rev['series']" title="Money received" column-header="Received" /></div>
            @else
                <p class="py-10 text-center text-sm text-gray-500">No payments were received in this period.</p>
            @endif

            @if (count($rev['byMethod']))
                <h3 class="mt-6 mb-3 text-sm font-semibold text-gray-800">By payment method</h3>
                <x-hbar-list :items="$rev['byMethod']" />
            @endif
        </section>

        {{-- visits --}}
        <section class="rounded-lg bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-800">Visits per {{ $per }}</h2>
            @if ($att['total'] > 0)
                <div class="mt-3"><x-bar-chart :bars="$att['series']" title="Visits" column-header="Visits" /></div>
            @else
                <p class="py-10 text-center text-sm text-gray-500">No visits were recorded in this period.</p>
            @endif
        </section>

        @if ($att['total'] > 0)
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-lg bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-gray-800">Busiest days of the week</h2>
                    <div class="mt-3"><x-bar-chart :bars="$att['weekdays']" title="Visits by weekday" column-header="Visits" :emphasis="true" :width="380" /></div>
                </section>
                <section class="rounded-lg bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-gray-800">Busiest hours (check-in time)</h2>
                    <div class="mt-3"><x-bar-chart :bars="$att['hours']" title="Visits by hour" column-header="Visits" :emphasis="true" :width="380" /></div>
                </section>
            </div>
        @endif

        {{-- memberships --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-800">Memberships sold by plan</h2>
                <div class="mt-4">
                    @if (count($mem['byPlan']))
                        <x-hbar-list :items="$mem['byPlan']" />
                    @else
                        <p class="py-6 text-center text-sm text-gray-500">No memberships were sold in this period.</p>
                    @endif
                </div>
            </section>
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-800">Members right now</h2>
                <dl class="mt-4 grid grid-cols-3 gap-4 text-sm">
                    <div><dt class="text-gray-500">Active</dt><dd class="text-3xl font-bold text-gray-900">{{ $mem['active'] }}</dd></div>
                    <div><dt class="text-gray-500">Ending in 7 days</dt><dd class="text-3xl font-bold text-gray-900">{{ $mem['expiring'] }}</dd></div>
                    <div><dt class="text-gray-500">Frozen</dt><dd class="text-3xl font-bold text-gray-900">{{ $mem['frozen'] }}</dd></div>
                </dl>
                <a href="{{ route('admin.memberships.index', ['status' => 'expiring']) }}" class="mt-4 inline-block text-sm text-indigo-600 hover:underline">See who is ending soon</a>
            </section>
        </div>

        {{-- classes --}}
        <section class="rounded-lg bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-800">Classes</h2>
            @if ($cls['sessions'] > 0)
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                    <div><dt class="text-gray-500">Sessions</dt><dd class="text-2xl font-bold text-gray-900">{{ $cls['sessions'] }}</dd></div>
                    <div><dt class="text-gray-500">Places booked</dt><dd class="text-2xl font-bold text-gray-900">{{ $cls['booked'] }}</dd></div>
                    <div><dt class="text-gray-500">Seats filled</dt><dd class="text-2xl font-bold text-gray-900">{{ $cls['fillRate'] !== null ? $cls['fillRate'].'%' : '—' }}</dd></div>
                    <div><dt class="text-gray-500">No-shows</dt><dd class="text-2xl font-bold text-gray-900">{{ $cls['noShows'] }}</dd></div>
                    <div><dt class="text-gray-500">Late cancellations</dt><dd class="text-2xl font-bold text-gray-900">{{ $cls['lateCancels'] }}</dd></div>
                </dl>
                <div class="mt-5 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr><th class="py-2 pe-4">Class</th><th class="py-2 pe-4">Sessions</th><th class="py-2 pe-4">Booked</th><th class="py-2 pe-4">Came</th><th class="py-2">Seats filled</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($cls['perClass'] as $row)
                                <tr>
                                    <td class="py-2 pe-4 font-medium text-gray-900">{{ $row['name'] }}</td>
                                    <td class="py-2 pe-4 tabular-nums text-gray-700">{{ $row['sessions'] }}</td>
                                    <td class="py-2 pe-4 tabular-nums text-gray-700">{{ $row['booked'] }}</td>
                                    <td class="py-2 pe-4 tabular-nums text-gray-700">{{ $row['attended'] }}</td>
                                    <td class="py-2 tabular-nums text-gray-700">{{ $row['seats'] > 0 ? round($row['booked'] / $row['seats'] * 100).'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="py-6 text-center text-sm text-gray-500">No classes were scheduled in this period.</p>
            @endif
        </section>
    </div>
</x-app-layout>
