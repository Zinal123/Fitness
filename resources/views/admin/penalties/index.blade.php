@php
    $input = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'acknowledged' => 'bg-green-100 text-green-700',
        'waived' => 'bg-gray-100 text-gray-600',
        default => 'bg-amber-100 text-amber-800',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Penalties</h1>
    </x-slot>

    <div class="space-y-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <form method="GET" action="{{ route('admin.penalties.index') }}" class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap">
                <input aria-label="Member name, email or phone" type="search" name="search" value="{{ request('search') }}" placeholder="Member name, email or phone" class="{{ $input }} w-full sm:w-60">
                <select aria-label="Status" name="status" class="{{ $input }}">
                    <option value="">Any status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ request('from') }}" aria-label="From" class="{{ $input }}">
                <input type="date" name="to" value="{{ request('to') }}" aria-label="To" class="{{ $input }}">
                <x-primary-button>Filter</x-primary-button>
                @if (request()->hasAny(['search', 'status', 'from', 'to']))
                    <a href="{{ route('admin.penalties.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                @endif
            </form>

            @can('penalties.export')
                <a href="{{ route('admin.penalties.export', request()->only(['search', 'status', 'from', 'to'])) }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Download CSV</a>
            @endcan
        </div>

        <p class="text-xs text-gray-500">To issue a penalty, open the member's page and use its <em>Penalties</em> tab.</p>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Issued</th>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Rule and reason</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($penalties as $penalty)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ $penalty->created_at->format('d M Y') }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.users.show', ['user' => $penalty->customer_id, 'tab' => 'penalties']) }}" class="font-medium text-indigo-700 hover:underline">{{ $penalty->customer?->name }}</a>
                                <p class="text-xs text-gray-500">{{ $penalty->customer?->email }}</p>
                            </td>
                            <td class="max-w-sm px-4 py-3">
                                @if ($penalty->rule_title)<p class="font-medium text-gray-800">{{ $penalty->rule_title }}</p>@endif
                                <p class="text-gray-600">{{ \Illuminate\Support\Str::limit($penalty->reason, 140) }}</p>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ $penalty->amount !== null ? \App\Support\Money::format($penalty->amount) : '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($penalty->status) }}">{{ $penalty->status_label }}</span></td>
                            <td class="px-4 py-3 text-gray-500">{{ $penalty->issuer?->name ?? 'a former staff member' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No penalties found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($penalties->hasPages())
            <div>{{ $penalties->links() }}</div>
        @endif
    </div>
</x-app-layout>
