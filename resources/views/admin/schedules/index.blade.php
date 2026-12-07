<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Client schedules</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <form method="GET" action="{{ route('admin.schedules.index') }}" class="flex flex-wrap items-center gap-2">
                <input aria-label="Search customer" type="search" name="search" value="{{ request('search') }}" placeholder="Search customer"
                       class="w-full sm:w-72 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @can('schedules.all')
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="unassigned" value="1" @checked($unassigned) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        No trainer yet
                    </label>
                @endcan
                <x-primary-button>Search</x-primary-button>
                @if (request('search') || $unassigned)
                    <a href="{{ route('admin.schedules.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                @endif
            </form>
            <p class="text-sm text-gray-500">
                @can('schedules.all')
                    Pick a customer to plan their week.
                @else
                    Your clients. Ask an admin if someone is missing.
                @endcan
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Customer</th>
                        @can('schedules.all')
                            <th class="px-4 py-3">Trainer</th>
                        @endcan
                        <th class="px-4 py-3">Exercises scheduled</th>
                        <th class="px-4 py-3">Days covered</th>
                        <th class="px-4 py-3">Done this week</th>
                        @if ($lastVisits !== null)
                            <th class="px-4 py-3">Last visit</th>
                        @endif
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($customers as $customer)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $customer->avatar_url }}" alt="" class="h-9 w-9 rounded-full object-cover">
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $customer->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $customer->email }}</p>
                                    </div>
                                </div>
                            </td>
                            @can('schedules.all')
                                <td class="px-4 py-3 text-gray-600">
                                    @if ($customer->trainer)
                                        {{ $customer->trainer->name }}
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Not assigned</span>
                                    @endif
                                </td>
                            @endcan
                            <td class="px-4 py-3 text-gray-600">{{ $customer->scheduled_exercises_count }}</td>
                            <td class="px-4 py-3">
                                @php
                                    $days = $daysCovered[$customer->id] ?? 0;
                                @endphp
                                @if ($days)
                                    <span class="text-gray-700">{{ $days }} / 7</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">No schedule yet</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $total = $customer->scheduled_exercises_count;
                                    $done = min((int) ($doneThisWeek[$customer->id] ?? 0), $total);
                                    $pct = $total ? (int) round($done / $total * 100) : 0;
                                @endphp
                                @if ($total)
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-24 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-green-500" style="width: {{ $pct }}%"></div></div>
                                        <span class="text-xs text-gray-600">{{ $done }}/{{ $total }}</span>
                                    </div>
                                @else
                                    <span class="text-gray-500">—</span>
                                @endif
                            </td>
                            @if ($lastVisits !== null)
                                @php
                                    $lastVisit = $lastVisits[$customer->id] ?? null;
                                    $quietDays = $lastVisit ? (int) $lastVisit->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null;
                                @endphp
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if (! $lastVisit)
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Never</span>
                                    @elseif ($quietDays >= 7)
                                        <a href="{{ route('admin.schedules.attendance', $customer) }}" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 hover:underline">{{ $quietDays }} days ago</a>
                                    @else
                                        <a href="{{ route('admin.schedules.attendance', $customer) }}" class="text-gray-700 hover:underline">{{ $quietDays === 0 ? 'Today' : ($quietDays === 1 ? 'Yesterday' : $quietDays.' days ago') }}</a>
                                    @endif
                                </td>
                            @endif
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.schedules.show', $customer) }}" class="font-medium text-indigo-600 hover:underline">Manage schedule</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">{{ auth()->user()->can('schedules.all') ? 'No customers found.' : 'No clients are assigned to you yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $customers->links() }}</div>
        @endif
    </div>
</x-app-layout>
