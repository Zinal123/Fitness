@php($select = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500')

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Training videos</h1>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-6">
        <p class="text-sm text-gray-600">You have watched <span class="font-semibold text-gray-900">{{ $watchedCount }}</span> of {{ $publishedCount }} {{ str('video')->plural($publishedCount) }}.</p>

        <form method="GET" action="{{ route('my-videos') }}" class="flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center">
            <input aria-label="Search videos" type="search" name="search" value="{{ request('search') }}" placeholder="Search videos" class="w-full sm:max-w-xs {{ $select }}">

            <select name="category" class="{{ $select }}" aria-label="Body part">
                <option value="">Any body part</option>
                @foreach (\App\Models\MuscleGroup::labels() as $value => $label)
                    <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select name="difficulty" class="{{ $select }}" aria-label="Difficulty">
                <option value="">Any difficulty</option>
                @foreach (\App\Models\Exercise::DIFFICULTIES as $value => $label)
                    <option value="{{ $value }}" @selected(request('difficulty') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select name="length" class="{{ $select }}" aria-label="Length">
                <option value="">Any length</option>
                @foreach (\App\Models\Video::LENGTHS as $value => $label)
                    <option value="{{ $value }}" @selected(request('length') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select name="watched" class="{{ $select }}" aria-label="Watched">
                <option value="">Watched and new</option>
                <option value="no" @selected(request('watched') === 'no')>Not watched yet</option>
                <option value="yes" @selected(request('watched') === 'yes')>Watched</option>
            </select>

            <div class="flex gap-2">
                <x-primary-button>Filter</x-primary-button>
                @if (request()->hasAny(['search', 'category', 'difficulty', 'length', 'watched']))
                    <a href="{{ route('my-videos') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                @endif
            </div>
        </form>

        @if ($videos->isEmpty())
            <p class="rounded-lg bg-white p-10 text-center text-gray-500 shadow-sm">
                {{ request()->hasAny(['search', 'category', 'difficulty', 'length', 'watched']) ? 'No videos match these choices.' : 'No videos have been published yet. Check back soon.' }}
            </p>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($videos as $video)
                    <li class="overflow-hidden rounded-lg bg-white shadow-sm">
                        <a href="{{ route('my-videos.show', $video) }}" class="block">
                            <div class="relative aspect-video bg-gray-100">
                                @if ($video->thumbnail_url)
                                    <img src="{{ $video->thumbnail_url }}" alt="" class="h-full w-full object-cover">
                                @else
                                    <span class="flex h-full items-center justify-center text-sm text-gray-500">No picture</span>
                                @endif
                                <span class="absolute bottom-2 right-2 rounded bg-black/70 px-1.5 py-0.5 text-xs tabular-nums text-white">{{ $video->duration_label }}</span>
                                @if ($video->watched)
                                    <span class="absolute left-2 top-2 rounded-full bg-green-600 px-2 py-0.5 text-xs font-medium text-white">Watched</span>
                                @endif
                            </div>
                            <div class="p-4">
                                <p class="font-medium text-gray-900">{{ $video->title }}</p>
                                <p class="mt-1 text-xs text-gray-500">{{ $video->category_label }} &middot; {{ $video->difficulty_label }}</p>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($videos->hasPages())
                <div>{{ $videos->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
