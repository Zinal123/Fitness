<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Audit log</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="border-b border-gray-100 p-4">
            <p class="mb-3 text-sm text-gray-500">A permanent record of sign-ins, changes to users, roles, memberships and money, and who looked at sensitive cycle data. Health values are never stored here.</p>

            <form method="GET" action="{{ route('admin.audit.index') }}" class="flex flex-col gap-3 lg:flex-row lg:items-center">
                <input aria-label="Search person, description or IP" type="search" name="search" value="{{ request('search') }}" placeholder="Search person, description or IP"
                       class="w-full lg:max-w-xs rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                <select aria-label="Action" name="action" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                    @endforeach
                </select>

                <label class="flex items-center gap-2 text-sm text-gray-600">From
                    <input type="date" name="from" value="{{ request('from') }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-600">To
                    <input type="date" name="to" value="{{ request('to') }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>

                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    @if (request()->hasAny(['search', 'action', 'from', 'to']))
                        <a href="{{ route('admin.audit.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Who</th>
                        <th class="px-4 py-3">Action</th>
                        <th class="px-4 py-3">What happened</th>
                        <th class="px-4 py-3">From</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($logs as $log)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                {{ $log->created_at->format('d M Y') }}
                                <span class="block text-xs text-gray-500">{{ $log->created_at->format('H:i:s') }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($log->actor)
                                    <span class="font-medium text-gray-900">{{ $log->actor->name }}</span>
                                    <span class="block text-xs text-gray-500">{{ $log->actor->email }}</span>
                                @else
                                    <span class="text-gray-500">visitor / system</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $log->badge }}">{{ $log->action }}</span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $log->description }}
                                @if ($log->changes)
                                    <details class="mt-1 text-xs text-gray-500">
                                        <summary class="cursor-pointer text-indigo-600">Details</summary>
                                        <dl class="mt-1 space-y-0.5">
                                            @foreach ($log->changes as $field => $change)
                                                <div>
                                                    <dt class="inline font-mono text-gray-700">{{ $field }}</dt>:
                                                    <dd class="inline">
                                                        @if (is_array($change) && count($change) === 2)
                                                            <span class="text-red-600">{{ is_array($change[0]) ? implode(', ', $change[0]) ?: '—' : ($change[0] ?? '—') }}</span>
                                                            &rarr;
                                                            <span class="text-green-700">{{ is_array($change[1]) ? implode(', ', $change[1]) ?: '—' : ($change[1] ?? '—') }}</span>
                                                        @else
                                                            {{ json_encode($change) }}
                                                        @endif
                                                    </dd>
                                                </div>
                                            @endforeach
                                        </dl>
                                    </details>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-500">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">Nothing recorded for these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $logs->links() }}</div>
        @endif
    </div>
</x-app-layout>
