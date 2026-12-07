<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Promo codes</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-gray-500">Discount codes customers type when they buy a plan online, or staff type when selling at the desk.</p>
            @can('create', \App\Models\PromoCode::class)
                <a href="{{ route('admin.promo-codes.create') }}" class="inline-flex shrink-0 items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New code</a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Offer</th>
                        <th class="px-4 py-3">Valid</th>
                        <th class="px-4 py-3">Used</th>
                        <th class="px-4 py-3">Given away</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($codes as $code)
                        @php
                            $state = $code->state;
                            $badge = match ($state) {
                                'active' => 'bg-green-100 text-green-700',
                                'scheduled' => 'bg-sky-100 text-sky-700',
                                'expired', 'used_up' => 'bg-amber-100 text-amber-700',
                                default => 'bg-gray-100 text-gray-600',
                            };
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <p class="font-mono font-semibold text-gray-900">{{ $code->code }}</p>
                                @if ($code->description)
                                    <p class="max-w-xs truncate text-xs text-gray-500">{{ $code->description }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $code->offer_label }}
                                <p class="text-xs text-gray-500">{{ $code->plan?->name ?? 'Any plan' }}</p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                @if ($code->starts_on || $code->expires_on)
                                    {{ $code->starts_on?->format('d M Y') ?? 'Now' }} &ndash; {{ $code->expires_on?->format('d M Y') ?? 'No end' }}
                                @else
                                    Always
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $code->redemptions_count }}{{ $code->max_uses ? ' / '.$code->max_uses : '' }}
                                <p class="text-xs text-gray-500">{{ $code->max_uses_per_customer }} per customer</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ \App\Support\Money::format($code->redemptions_sum_discount_amount ?? 0) }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ ucfirst(str_replace('_', ' ', $state)) }}</span></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                    @can('update', $code)
                                        <a href="{{ route('admin.promo-codes.edit', $code) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $code)
                                        <form method="POST" action="{{ route('admin.promo-codes.destroy', $code) }}" onsubmit="return confirm('Delete promo code {{ addslashes($code->code) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">No promo codes yet. Create the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($codes->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $codes->links() }}</div>
        @endif
    </div>
</x-app-layout>
