@php($input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500')

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Account deletion requests</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-4">
        <p class="text-sm text-gray-600">
            Erasing deletes the member's personal data and files for good. Payments, receipts, refunds, membership dates, visits and
            class bookings stay, without name or contact details; the name behind the receipts is stored with the request, encrypted.
            Backups keep older copies until they expire.
        </p>

        <nav class="flex gap-2" aria-label="Which requests">
            @foreach (['waiting' => "Waiting ({$waiting})", 'done' => 'Answered'] as $key => $label)
                <a href="{{ route('admin.data-requests.index', ['tab' => $key]) }}"
                   class="rounded-md px-3 py-1.5 text-sm {{ $tab === $key ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @forelse ($items as $item)
            <article class="rounded-lg bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-gray-900">
                        {{ $item->customer->name }}
                        @unless ($item->customer->erased_at)
                            <span class="text-sm font-normal text-gray-500">({{ $item->customer->email }})</span>
                        @endunless
                        <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">{{ $item->status_label }}</span>
                    </p>
                    <span class="text-xs text-gray-500">sent {{ $item->created_at->format('d M Y H:i') }}</span>
                </div>

                @if ($item->reason)
                    <p class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-800">{{ $item->reason }}</p>
                @endif

                @if (! $item->isPending())
                    <p class="mt-2 text-xs text-gray-600">
                        {{ $item->status_label }}@if ($item->decided_at) {{ $item->decided_at->format('d M Y H:i') }}@endif
                        @if ($item->decider) by {{ $item->decider->name }} @endif
                        @if ($item->billing_name) &middot; name on the receipts: {{ $item->billing_name }} @endif
                        @if ($item->staff_note) &middot; note: {{ $item->staff_note }} @endif
                    </p>
                @else
                    @php($check = $checks[$item->id])

                    @foreach ($check['blockers'] as $blocker)
                        <p class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-800"><strong>Cannot erase yet:</strong> {{ $blocker }}</p>
                    @endforeach
                    @foreach ($check['warnings'] as $warning)
                        <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900">{{ $warning }}</p>
                    @endforeach

                    @can('data_requests.erase')
                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            @if ($check['blockers'] === [])
                                <form method="POST" action="{{ route('admin.data-requests.approve', $item) }}" class="space-y-2 rounded-md border border-red-300 p-3" onsubmit="return confirm('Erase this member\'s data for good? This cannot be undone.')">
                                    @csrf
                                    <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Erase the data</p>
                                    @if ($check['membership'])
                                        <label class="flex items-start gap-2 text-xs text-gray-700"><input type="checkbox" name="end_membership" value="1" class="mt-0.5 rounded border-gray-300"> Cancel the running membership (no refund)</label>
                                    @endif
                                    <label class="block text-xs text-gray-600">Type <strong>ERASE</strong> to confirm <input name="confirm" required autocomplete="off" class="{{ $input }}"></label>
                                    <x-danger-button>Erase for good</x-danger-button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('admin.data-requests.decline', $item) }}" class="space-y-2 rounded-md border border-gray-200 p-3">
                                @csrf
                                <p class="text-xs font-semibold uppercase tracking-wider text-gray-600">Not now</p>
                                <label class="block text-xs text-gray-600">Why (the member sees this) <textarea name="note" rows="2" required minlength="3" maxlength="500" class="{{ $input }}"></textarea></label>
                                <x-secondary-button type="submit">Decline</x-secondary-button>
                            </form>
                        </div>
                    @endcan
                @endif
            </article>
        @empty
            <div class="rounded-lg bg-white p-10 text-center text-sm text-gray-500 shadow-sm">{{ $tab === 'waiting' ? 'Nothing is waiting.' : 'Nothing answered yet.' }}</div>
        @endforelse

        @if ($items->hasPages())
            <div>{{ $items->links() }}</div>
        @endif
    </div>
</x-app-layout>
