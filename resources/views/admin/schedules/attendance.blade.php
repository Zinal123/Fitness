@php
    $last = $stats['last_visit'];
    $quiet = $last ? (int) $last->checked_in_at->startOfDay()->diffInDays(now()->startOfDay()) : null;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Schedule</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">{{ $customer->name }}'s visits</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if ($last === null)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{{ $customer->name }} has not been checked in at the front desk yet.</div>
        @elseif ($quiet >= 7)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                {{ $customer->name }} has not visited for <strong>{{ $quiet }} days</strong> (last visit {{ $last->checked_in_at->format('D, d M Y') }}). It may be time to get in touch.
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-4">
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Day streak</p>
                <p class="mt-1 text-3xl font-bold text-orange-500">{{ $stats['streak'] }}</p>
                <p class="text-xs text-gray-500">days in a row</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">This week</p>
                <p class="mt-1 text-3xl font-bold text-indigo-600">{{ $stats['this_week'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">This month</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ $stats['this_month'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">All time</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ $stats['total'] }}</p>
            </div>
        </div>

        <section class="rounded-lg bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-800">Visits per week <span class="text-sm font-normal text-gray-500">(last 12 weeks)</span></h2>
            @if (collect($weeks)->sum('value') > 0)
                <div class="mt-3"><x-bar-chart :bars="$weeks" title="Visits per week" column-header="Visits" /></div>
            @else
                <p class="py-8 text-center text-sm text-gray-500">No visits in the last 12 weeks.</p>
            @endif
        </section>

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">All visits <span class="text-sm font-normal text-gray-500">(read-only, recorded at the front desk)</span></h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($visits as $visit)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                        <span class="font-medium text-gray-900">{{ $visit->checked_in_at->format('D, d M Y') }}</span>
                        <span class="text-gray-600">
                            {{ $visit->checked_in_at->format('H:i') }}@if ($visit->checked_out_at) – {{ $visit->checked_out_at->format('H:i') }}@endif
                        </span>
                        <span class="text-gray-500">{{ $visit->duration_label ?? ($visit->is_inside ? 'inside now' : 'no check-out') }}</span>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-gray-500">No visits recorded yet.</li>
                @endforelse
            </ul>
            @if ($visits->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $visits->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
