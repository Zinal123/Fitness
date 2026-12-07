{{-- The conversation of one feedback ticket. Needs $ticket (with replies.author loaded) and $viewer: 'staff' or 'member'. --}}
@php
    $badge = fn (string $status) => match ($status) {
        'resolved' => 'bg-green-100 text-green-700',
        'closed' => 'bg-gray-100 text-gray-600',
        'in_progress' => 'bg-blue-100 text-blue-700',
        default => 'bg-amber-100 text-amber-800',
    };
    $mine = fn (bool $fromStaff) => ($viewer === 'staff') === $fromStaff;
@endphp

<div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
        <span class="rounded-full px-2 py-0.5 font-medium {{ $badge($ticket->status) }}">{{ $ticket->status_label }}</span>
        <span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-700">{{ $ticket->kind_label }}</span>
        {{ $ticket->created_at->format('d M Y H:i') }}
    </div>

    <div class="flex {{ $viewer === 'member' ? 'justify-end' : 'justify-start' }}">
        <div class="max-w-xl rounded-lg px-4 py-3 text-sm {{ $viewer === 'member' ? 'bg-indigo-50' : 'bg-gray-100' }}">
            <p class="text-xs font-medium text-gray-600">{{ $viewer === 'member' ? 'You' : ($ticket->customer?->name ?? 'Member') }} &middot; {{ $ticket->created_at->format('d M Y H:i') }}</p>
            <p class="mt-1 whitespace-pre-line text-gray-900">{{ $ticket->body }}</p>
        </div>
    </div>

    @foreach ($ticket->replies as $reply)
        <div class="flex {{ $mine($reply->from_staff) ? 'justify-end' : 'justify-start' }}">
            <div class="max-w-xl rounded-lg px-4 py-3 text-sm {{ $reply->from_staff ? 'bg-green-50' : 'bg-gray-100' }}">
                <p class="text-xs font-medium text-gray-600">
                    @if ($mine($reply->from_staff))
                        You
                    @elseif ($reply->from_staff)
                        {{ $reply->author?->name ?? 'The gym' }}
                    @else
                        {{ $ticket->customer?->name ?? 'Member' }}
                    @endif
                    &middot; {{ $reply->created_at->format('d M Y H:i') }}
                </p>
                <p class="mt-1 whitespace-pre-line text-gray-900">{{ $reply->body }}</p>
            </div>
        </div>
    @endforeach
</div>
