<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('my-videos') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Videos</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">{{ $video->title }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <div class="overflow-hidden rounded-lg bg-black shadow-sm">
            <video controls controlsList="nodownload" preload="metadata" class="aspect-video w-full" @if ($video->thumbnail_url) poster="{{ $video->thumbnail_url }}" @endif>
                <source src="{{ route('my-videos.stream', $video) }}" type="{{ $video->video_mime }}">
                Your browser cannot play this video.
            </video>
        </div>

        <section class="rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-600">
                    {{ $video->category_label }} &middot; {{ $video->difficulty_label }} &middot; <span class="tabular-nums">{{ $video->duration_label }}</span>
                    @if ($video->exercise) &middot; {{ $video->exercise->name }} @endif
                </p>

                @can('my_videos.track')
                    @if ($watched)
                        <form method="POST" action="{{ route('my-videos.unwatched', $video) }}" class="flex items-center gap-3">
                            @csrf @method('DELETE')
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Watched {{ $watched->watched_at->format('d M Y') }}</span>
                            <button class="text-xs text-gray-500 hover:underline">Undo</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('my-videos.watched', $video) }}">
                            @csrf
                            <button class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-500">Mark as watched</button>
                        </form>
                    @endif
                @endcan
            </div>

            @if (filled($video->description))
                <p class="mt-4 whitespace-pre-line text-sm text-gray-700">{{ $video->description }}</p>
            @endif
        </section>

        @if ($more->isNotEmpty())
            <section>
                <h2 class="mb-3 font-semibold text-gray-800">More for {{ strtolower($video->category_label) }}</h2>
                <ul class="grid gap-4 sm:grid-cols-2">
                    @foreach ($more as $other)
                        <li>
                            <a href="{{ route('my-videos.show', $other) }}" class="flex items-center gap-3 rounded-lg bg-white p-3 shadow-sm hover:bg-gray-50">
                                @if ($other->thumbnail_url)
                                    <img src="{{ $other->thumbnail_url }}" alt="" class="h-14 w-24 rounded object-cover">
                                @else
                                    <span class="flex h-14 w-24 items-center justify-center rounded bg-gray-100 text-xs text-gray-500">No picture</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-gray-900">{{ $other->title }}</span>
                                    <span class="block text-xs text-gray-500">{{ $other->duration_label }}@if ($other->watched) &middot; Watched @endif</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
