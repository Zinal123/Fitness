@php
    use App\Support\Money;
    $chip = fn (bool $on) => 'rounded-lg border px-4 py-3 text-sm transition '.($on ? 'border-indigo-600 bg-indigo-50' : 'border-gray-200 bg-white hover:bg-gray-50');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Memberships</h1>
    </x-slot>

    <div class="space-y-6">
        {{-- Quick filters --}}
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a href="{{ route('admin.memberships.index', ['status' => 'active']) }}" class="{{ $chip(request('status') === 'active') }}">
                <span class="block text-2xl font-bold text-green-600">{{ $counts['active'] }}</span>
                <span class="text-gray-600">Active memberships</span>
            </a>
            <a href="{{ route('admin.memberships.index', ['status' => 'expiring']) }}" class="{{ $chip(request('status') === 'expiring') }}">
                <span class="block text-2xl font-bold text-amber-600">{{ $counts['expiring'] }}</span>
                <span class="text-gray-600">Expiring in the next 7 days</span>
            </a>
            <a href="{{ route('admin.memberships.index', ['status' => 'upcoming']) }}" class="{{ $chip(request('status') === 'upcoming') }}">
                <span class="block text-2xl font-bold text-sky-600">{{ $counts['upcoming'] }}</span>
                <span class="text-gray-600">Starting soon (renewals)</span>
            </a>
            <a href="{{ route('admin.memberships.index', ['status' => 'frozen']) }}" class="{{ $chip(request('status') === 'frozen') }}">
                <span class="block text-2xl font-bold text-violet-600">{{ $counts['frozen'] }}</span>
                <span class="text-gray-600">Frozen right now</span>
            </a>
        </div>

        <div class="rounded-lg bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
                <form method="GET" action="{{ route('admin.memberships.index') }}" class="flex flex-1 flex-col gap-3 sm:flex-row">
                    <input aria-label="Search customer name, email or phone" type="search" name="search" value="{{ request('search') }}" placeholder="Search customer name, email or phone"
                           class="w-full sm:max-w-xs rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                    <select aria-label="Plan" name="plan" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All plans</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) request('plan') === (string) $plan->id)>{{ $plan->name }}</option>
                        @endforeach
                    </select>

                    <select aria-label="Status" name="status" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Any status</option>
                        @foreach (['active' => 'Active', 'expiring' => 'Expiring in 7 days', 'frozen' => 'Frozen', 'upcoming' => 'Upcoming', 'expired' => 'Expired', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <div class="flex gap-2">
                        <x-primary-button>Filter</x-primary-button>
                        @if (request()->hasAny(['search', 'plan', 'status']))
                            <a href="{{ route('admin.memberships.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                        @endif
                    </div>
                </form>

                @can('create', \App\Models\Membership::class)
                    <a href="{{ route('admin.memberships.create') }}" class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ Sell membership</a>
                @endcan
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Gender</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3">Status</th>
                            @can('viewAny', \App\Models\Payment::class)
                                <th class="px-4 py-3">Paid</th>
                            @endcan
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($memberships as $membership)
                            @php($status = $membership->status)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-900">
                                        {{ $membership->customer->name }}
                                        @if ($membership->customer->trashed())
                                            <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-500">customer deleted</span>
                                        @endif
                                    </p>
                                    <p class="text-xs text-gray-500">{{ $membership->customer->email }}</p>
                                </td>
                                <td class="px-4 py-3 text-gray-700">{{ $membership->customer->gender ? ucfirst($membership->customer->gender) : '—' }}</td>
                                <td class="px-4 py-3 text-gray-700">
                                    {{ $membership->plan->name }}
                                    @if ($membership->is_trial)<span class="ms-1 rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-700">Trial</span>@endif
                                    @if ($membership->auto_renew && in_array($status, ['active', 'frozen', 'upcoming'], true))<span class="block text-xs text-gray-500">auto-renew on</span>@endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                    {{ $membership->starts_on->format('d M Y') }} – {{ $membership->ends_on->format('d M Y') }}
                                    @if ($status === 'active')
                                        <span class="block text-xs {{ $membership->days_left <= 7 ? 'font-medium text-amber-600' : 'text-gray-500' }}">{{ $membership->days_left }} {{ str('day')->plural($membership->days_left) }} left</span>
                                    @elseif ($status === 'frozen')
                                        <span class="block text-xs text-violet-600">paused until {{ $membership->runningFreeze()->ends_on->format('d M') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3"><x-membership-status :status="$status" /></td>
                                @can('viewAny', \App\Models\Payment::class)
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                                        {{ Money::format($membership->amount_paid) }}
                                        <span class="block text-xs text-gray-500">{{ \App\Models\Payment::METHODS[$membership->payment_method] ?? $membership->payment_method }}</span>
                                    </td>
                                @endcan
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                        @can('viewAny', \App\Models\Payment::class)
                                            <a href="{{ route('admin.payments.index', ['search' => $membership->customer->email]) }}" class="text-gray-600 hover:underline">Receipts</a>
                                        @endcan
                                        @can('freeze', $membership)
                                            @if (in_array($status, ['active', 'frozen', 'upcoming'], true))
                                                <a href="{{ route('admin.memberships.freeze.create', $membership) }}" class="text-violet-600 hover:underline">{{ $status === 'frozen' ? 'Frozen' : 'Freeze' }}</a>
                                            @endif
                                        @endcan
                                        @can('extend', $membership)
                                            @if ($status !== 'cancelled')
                                                <a href="{{ route('admin.memberships.extend.create', $membership) }}" class="text-sky-700 hover:underline">Extend</a>
                                            @endif
                                        @endcan
                                        @can('update', $membership)
                                            <a href="{{ route('admin.memberships.edit', $membership) }}" class="text-indigo-600 hover:underline">Edit</a>
                                            @if (! in_array($status, ['cancelled', 'expired'], true))
                                                <form method="POST" action="{{ route('admin.memberships.cancel', $membership) }}" onsubmit="return confirm('Cancel this membership for {{ addslashes($membership->customer->name) }}? Access ends immediately.')">
                                                    @csrf @method('PATCH')
                                                    <button class="text-amber-600 hover:underline">Cancel</button>
                                                </form>
                                            @endif
                                        @endcan
                                        @can('delete', $membership)
                                            <form method="POST" action="{{ route('admin.memberships.destroy', $membership) }}" onsubmit="return confirm('Permanently delete this membership record? Use Cancel to keep the history.')">
                                                @csrf @method('DELETE')
                                                <button class="text-red-600 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"class="px-4 py-10 text-center text-gray-500">No memberships found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($memberships->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $memberships->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
