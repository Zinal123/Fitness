<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My messages</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-4">
        @forelse ($messages as $message)
            <article class="rounded-lg bg-white p-5 shadow-sm {{ in_array($message->id, $newIds, true) ? 'ring-2 ring-indigo-200' : '' }}">
                <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                    <span class="font-medium text-gray-800">{{ $message->broadcast_id ? 'Announcement' : ($message->sender?->name ?? 'Your gym') }}</span>
                    &middot; {{ $message->created_at->format('d M Y H:i') }}
                    @if (in_array($message->id, $newIds, true))
                        <span class="rounded-full bg-indigo-100 px-2 py-0.5 font-medium text-indigo-700">New</span>
                    @endif
                </p>
                @if ($message->title)
                    <h2 class="mt-2 font-semibold text-gray-900">{{ $message->title }}</h2>
                @endif
                <p class="mt-2 whitespace-pre-line text-sm text-gray-800">{{ $message->body }}</p>
            </article>
        @empty
            <div class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">No messages yet. When your trainer writes to you, it appears here.</div>
        @endforelse

        @if ($messages->hasPages())
            <div>{{ $messages->links() }}</div>
        @endif
    </div>
</x-app-layout>
