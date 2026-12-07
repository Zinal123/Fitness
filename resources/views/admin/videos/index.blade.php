<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Training videos</h1>
    </x-slot>

    @php($select = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500')

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
            <form method="GET" action="{{ route('admin.videos.index') }}" class="flex flex-1 flex-col gap-3 sm:flex-row sm:flex-wrap">
                <input aria-label="Search title or description" type="search" name="search" value="{{ request('search') }}" placeholder="Search title or description" class="w-full sm:max-w-xs {{ $select }}">

                <select aria-label="Muscle group" name="category" class="{{ $select }}">
                    <option value="">All categories</option>
                    @foreach (\App\Models\MuscleGroup::labels() as $value => $label)
                        <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select aria-label="Difficulty" name="difficulty" class="{{ $select }}">
                    <option value="">Any difficulty</option>
                    @foreach (\App\Models\Exercise::DIFFICULTIES as $value => $label)
                        <option value="{{ $value }}" @selected(request('difficulty') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select aria-label="Published or draft" name="status" class="{{ $select }}">
                    <option value="">Published and drafts</option>
                    <option value="published" @selected(request('status') === 'published')>Published</option>
                    <option value="draft" @selected(request('status') === 'draft')>Draft (hidden)</option>
                </select>

                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    @if (request()->hasAny(['search', 'category', 'difficulty', 'status']))
                        <a href="{{ route('admin.videos.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                    @endif
                </div>
            </form>

            @can('create', \App\Models\Video::class)
                <a href="{{ route('admin.videos.create') }}" class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ Upload video</a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Video</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Difficulty</th>
                        <th class="px-4 py-3">Length</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($videos as $video)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.videos.show', $video) }}" class="flex items-center gap-3">
                                    @if ($video->thumbnail_url)
                                        <img src="{{ $video->thumbnail_url }}" alt="" class="h-12 w-20 rounded object-cover">
                                    @else
                                        <span class="flex h-12 w-20 items-center justify-center rounded bg-gray-100 text-xs text-gray-500">No picture</span>
                                    @endif
                                    <span>
                                        <span class="block font-medium text-gray-900">{{ $video->title }}</span>
                                        @if ($video->exercise)<span class="block text-xs text-gray-500">{{ $video->exercise->name }}</span>@endif
                                    </span>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $video->category_label }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $video->difficulty_label }}</td>
                            <td class="px-4 py-3 tabular-nums text-gray-600">{{ $video->duration_label }}</td>
                            <td class="px-4 py-3">
                                @if ($video->is_published)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Published</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Draft</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                    <a href="{{ route('admin.videos.show', $video) }}" class="text-indigo-600 hover:underline">Watch</a>
                                    @can('update', $video)
                                        <a href="{{ route('admin.videos.edit', $video) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $video)
                                        <form method="POST" action="{{ route('admin.videos.destroy', $video) }}" onsubmit="return confirm('Delete {{ addslashes($video->title) }} and its file? This cannot be undone.')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No videos found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($videos->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $videos->links() }}</div>
        @endif
    </div>
</x-app-layout>
