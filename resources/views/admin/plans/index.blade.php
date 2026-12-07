<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Membership plans</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-gray-500">The price list shown on the website and used when you sell a membership.</p>
            @can('create', \App\Models\MembershipPlan::class)
                <a href="{{ route('admin.plans.create') }}" class="inline-flex shrink-0 items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New plan</a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Plan</th>
                        <th class="px-4 py-3">Price</th>
                        <th class="px-4 py-3">Duration</th>
                        <th class="px-4 py-3">Sold</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($plans as $plan)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-900">
                                    {{ $plan->name }}
                                    @if ($plan->is_featured)
                                        <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Popular</span>
                                    @endif
                                </p>
                                @if ($plan->description)
                                    <p class="max-w-md truncate text-xs text-gray-500">{{ $plan->description }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $plan->formatted_price }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $plan->duration_label }} <span class="text-xs text-gray-500">({{ $plan->duration_days }} days)</span>
                                @if ($plan->trial_days > 0)<span class="block text-xs text-sky-700">{{ $plan->trial_days }}-day free trial</span>@endif
                                @if ($plan->grace_days > 0)<span class="block text-xs text-gray-500">{{ $plan->grace_days }}-day grace period</span>@endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $plan->memberships_count }}</td>
                            <td class="px-4 py-3">
                                @if ($plan->is_active)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                    @can('update', $plan)
                                        <a href="{{ route('admin.plans.edit', $plan) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $plan)
                                        <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" onsubmit="return confirm('Delete plan {{ addslashes($plan->name) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No plans yet. Create the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
