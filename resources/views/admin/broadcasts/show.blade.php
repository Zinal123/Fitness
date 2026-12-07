<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.broadcasts.index') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Announcements</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">{{ $broadcast->title }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                @include('admin.broadcasts._status', ['broadcast' => $broadcast])
                @can('broadcasts.create')
                    @if ($broadcast->status === 'scheduled')
                        <form method="POST" action="{{ route('admin.broadcasts.cancel', $broadcast) }}" onsubmit="return confirm('Cancel this announcement? Nobody will receive it.')">
                            @csrf
                            <button class="text-sm text-red-600 hover:underline">Cancel announcement</button>
                        </form>
                    @endif
                @endcan
            </div>

            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Audience</dt><dd class="font-medium text-gray-900">{{ $audiences[$broadcast->audience] ?? $broadcast->audience }}@if ($broadcast->trainer) : {{ $broadcast->trainer->name }}@endif</dd></div>
                <div><dt class="text-gray-500">Written by</dt><dd class="font-medium text-gray-900">{{ $broadcast->creator?->name ?? 'a former staff member' }}</dd></div>
                <div><dt class="text-gray-500">{{ $broadcast->sent_at ? 'Sent' : 'Scheduled for' }}</dt><dd class="font-medium text-gray-900">{{ ($broadcast->sent_at ?? $broadcast->scheduled_at)->format('d M Y H:i') }}</dd></div>
                <div><dt class="text-gray-500">Email</dt><dd class="font-medium text-gray-900">{{ $broadcast->send_email ? 'Also sent by email' : 'Inbox only' }}</dd></div>
            </dl>

            <p class="mt-4 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-800">{{ $broadcast->body }}</p>
        </section>

        @if ($broadcast->recipients_count > 0 || $broadcast->status === 'sent')
            <section class="grid gap-4 sm:grid-cols-3">
                @foreach ([['Reached', $broadcast->recipients_count], ['Emailed', $broadcast->emailed_count], ['Read', $broadcast->read_count]] as [$label, $value])
                    <div class="rounded-lg bg-white p-4 text-center shadow-sm">
                        <p class="text-2xl font-semibold text-gray-900">{{ $value }}</p>
                        <p class="text-xs uppercase tracking-wider text-gray-500">{{ $label }}@if ($label === 'Read' && $broadcast->recipients_count > 0) &middot; {{ round($broadcast->read_count * 100 / $broadcast->recipients_count) }}%@endif</p>
                    </div>
                @endforeach
            </section>
        @endif

        @if ($broadcast->status === 'failed')
            <p class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">Sending stopped part-way after {{ $broadcast->recipients_count }} members. Those members have it; the rest do not. Check the server log, then send a new announcement to the members who are missing it.</p>
        @endif

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Who received it</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($recipients as $message)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5">
                        <span><span class="font-medium text-gray-800">{{ $message->customer?->name }}</span> <span class="text-gray-500">{{ $message->customer?->email }}</span></span>
                        <span class="flex items-center gap-2 text-xs">
                            @if ($broadcast->send_email)
                                @if ($message->emailed_at)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-700">Emailed</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800">Not emailed</span>
                                @endif
                            @endif
                            @if ($message->read_at)
                                <span class="rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-700">Read {{ $message->read_at->diffForHumans() }}</span>
                            @else
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-600">Not read yet</span>
                            @endif
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-4 text-gray-500">@if ($broadcast->status === 'scheduled') Nobody yet: the list is worked out when it is sent. @else Nobody received it. @endif</li>
                @endforelse
            </ul>
        </section>

        @if ($recipients->hasPages())
            <div>{{ $recipients->links() }}</div>
        @endif
    </div>
</x-app-layout>
