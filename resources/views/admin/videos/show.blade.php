<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">{{ $video->title }}</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <div class="overflow-hidden rounded-lg bg-black shadow-sm">
            <video controls preload="metadata" class="aspect-video w-full" @if ($video->thumbnail_url) poster="{{ $video->thumbnail_url }}" @endif>
                <source src="{{ route('admin.videos.stream', $video) }}" type="{{ $video->video_mime }}">
                Your browser cannot play this video.
            </video>
        </div>

        <section class="rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p>
                    @if ($video->is_published)
                        <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Published {{ $video->published_at?->format('d M Y') }}</span>
                    @else
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Draft: hidden from members</span>
                    @endif
                </p>

                <div class="flex items-center gap-3 text-sm">
                    @can('publish', $video)
                        @if ($video->is_published)
                            <form method="POST" action="{{ route('admin.videos.unpublish', $video) }}">
                                @csrf @method('PATCH')
                                <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Hide from members</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.videos.publish', $video) }}">
                                @csrf @method('PATCH')
                                <button class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-500">Publish</button>
                            </form>
                        @endif
                    @endcan
                    @can('update', $video)
                        <a href="{{ route('admin.videos.edit', $video) }}" class="text-indigo-600 hover:underline">Edit</a>
                    @endcan
                    <a href="{{ route('admin.videos.index') }}" class="text-gray-600 hover:underline">All videos</a>
                </div>
            </div>

            @if (filled($video->description))
                <p class="mt-4 whitespace-pre-line text-sm text-gray-700">{{ $video->description }}</p>
            @endif

            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-gray-500">Category</dt><dd class="font-medium text-gray-900">{{ $video->category_label }}</dd></div>
                <div><dt class="text-gray-500">Difficulty</dt><dd class="font-medium text-gray-900">{{ $video->difficulty_label }}</dd></div>
                <div><dt class="text-gray-500">Length</dt><dd class="font-medium tabular-nums text-gray-900">{{ $video->duration_label }}</dd></div>
                <div><dt class="text-gray-500">Shows exercise</dt><dd class="font-medium text-gray-900">{{ $video->exercise?->name ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Marked watched by</dt><dd class="font-medium text-gray-900">{{ $video->watches_count }} {{ str('member')->plural($video->watches_count) }}</dd></div>
                <div><dt class="text-gray-500">File</dt><dd class="font-medium text-gray-900">{{ $video->size_label }}</dd></div>
                <div><dt class="text-gray-500">Uploaded by</dt><dd class="font-medium text-gray-900">{{ $video->creator?->name ?? '—' }}, {{ $video->created_at->format('d M Y') }}</dd></div>
            </dl>
        </section>
    </div>
</x-app-layout>
