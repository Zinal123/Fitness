@php
    $today = $stats['today'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My attendance</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        {{-- Today --}}
        @if ($today)
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                You checked in today at <strong>{{ $today->checked_in_at->format('H:i') }}</strong>.
                @if ($today->checked_out_at) You left at {{ $today->checked_out_at->format('H:i') }} ({{ $today->duration_label }}). Nice session! @elseif ($today->is_inside) Enjoy your workout! @endif
            </div>
        @else
            <div class="rounded-lg bg-white p-4 text-sm text-gray-600 shadow-sm">You haven't checked in today. Show your name or phone number at the front desk when you arrive.</div>
        @endif

        {{-- Numbers --}}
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

        {{-- History --}}
        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">My visits</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($visits as $visit)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                        <span class="font-medium text-gray-900">{{ $visit->checked_in_at->format('D, d M Y') }}</span>
                        <span class="text-gray-600">
                            {{ $visit->checked_in_at->format('H:i') }}
                            @if ($visit->checked_out_at) – {{ $visit->checked_out_at->format('H:i') }} @endif
                        </span>
                        <span class="text-gray-500">{{ $visit->duration_label ?? ($visit->is_inside ? 'inside now' : '') }}</span>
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
