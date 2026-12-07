<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Notifications</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-3">
        @can('my_messages.view')
            <p class="text-sm text-gray-600">Messages from your trainer and gym announcements are in <a href="{{ route('my-messages') }}" class="text-indigo-600 hover:underline">My messages</a>.</p>
        @endcan

        @forelse ($notices as $notice)
            @php($isNew = in_array($notice->id, $newIds, true))
            <article class="rounded-lg bg-white p-5 shadow-sm {{ $isNew ? 'ring-2 ring-indigo-200' : '' }}">
                <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                    <time datetime="{{ $notice->notified_at->toIso8601String() }}">{{ $notice->notified_at->format('d M Y H:i') }}</time>
                    @if ($isNew)
                        <span class="rounded-full bg-indigo-100 px-2 py-0.5 font-medium text-indigo-700">New</span>
                    @endif
                </p>
                <h2 class="mt-2 font-semibold text-gray-900">{{ $notice->title }}</h2>
                <p class="mt-1 text-sm text-gray-700">{{ $notice->body }}</p>
                @if ($notice->url)
                    <p class="mt-2 text-sm"><a href="{{ url($notice->url) }}" class="font-semibold text-indigo-600 hover:underline">Open<span class="sr-only">: {{ $notice->title }}</span></a></p>
                @endif
            </article>
        @empty
            <div class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">Nothing yet. Reminders and updates from the gym appear here.</div>
        @endforelse

        @if ($notices->hasPages())
            <div>{{ $notices->links() }}</div>
        @endif
    </div>
</x-app-layout>
