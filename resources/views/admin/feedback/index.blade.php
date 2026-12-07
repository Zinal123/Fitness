@php
    $input = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'resolved' => 'bg-green-100 text-green-700',
        'closed' => 'bg-gray-100 text-gray-600',
        'in_progress' => 'bg-blue-100 text-blue-700',
        default => 'bg-amber-100 text-amber-800',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Feedback and complaints</h1>
    </x-slot>

    <div class="space-y-4">
        <form method="GET" action="{{ route('admin.feedback.index') }}" class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            <input aria-label="Member name, email or phone" type="search" name="search" value="{{ request('search') }}" placeholder="Member name, email or phone" class="{{ $input }} w-full sm:w-60">
            <select aria-label="Status" name="status" class="{{ $input }}">
                <option value="">Any status</option>
                <option value="waiting" @selected(request('status') === 'waiting')>Waiting for us ({{ $waiting }})</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select aria-label="Feedback or complaint" name="kind" class="{{ $input }}">
                <option value="">Feedback and complaints</option>
                @foreach ($kinds as $value => $label)
                    <option value="{{ $value }}" @selected(request('kind') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-primary-button>Filter</x-primary-button>
            @if (request()->hasAny(['search', 'status', 'kind']))
                <a href="{{ route('admin.feedback.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
            @endif
        </form>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Last activity</th>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($tickets as $ticket)
                        <tr class="align-top hover:bg-gray-50">
                            <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ ($ticket->last_reply_at ?? $ticket->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800">{{ $ticket->customer?->name }}</p>
                                <p class="text-xs text-gray-500">{{ $ticket->customer?->email }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.feedback.show', $ticket) }}" class="font-medium text-indigo-700 hover:underline">{{ $ticket->subject }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $ticket->kind_label }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge($ticket->status) }}">{{ $ticket->status_label }}</span>
                                @if ($ticket->awaitsStaff())
                                    <span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Waiting for us</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">Nothing found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($tickets->hasPages())
            <div>{{ $tickets->links() }}</div>
        @endif
    </div>
</x-app-layout>
