<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Exercise library</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
            <form method="GET" action="{{ route('admin.exercises.index') }}" class="flex flex-1 flex-col gap-3 sm:flex-row">
                <input aria-label="Search name or equipment" type="search" name="search" value="{{ request('search') }}" placeholder="Search name or equipment"
                       class="w-full sm:max-w-xs rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                <select aria-label="Muscle group" name="muscle_group" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All muscle groups</option>
                    @foreach (\App\Models\MuscleGroup::grouped([request('muscle_group')]) as $part => $groups)
                        <optgroup label="{{ $part }}">
                            @foreach ($groups as $value => $label)
                                <option value="{{ $value }}" @selected(request('muscle_group') === $value)>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>

                <select aria-label="Status" name="status" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Any status</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>

                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    @if (request()->hasAny(['search', 'muscle_group', 'status']))
                        <a href="{{ route('admin.exercises.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                    @endif
                </div>
            </form>

            @can('create', \App\Models\Exercise::class)
                <a href="{{ route('admin.exercises.create') }}" class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New exercise</a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Exercise</th>
                        <th class="px-4 py-3">Muscle group</th>
                        <th class="px-4 py-3">Equipment</th>
                        <th class="px-4 py-3">In schedules</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($exercises as $exercise)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-900">
                                {{ $exercise->name }}
                                @if ($exercise->video_url)
                                    <a href="{{ $exercise->video_url }}" target="_blank" rel="noopener noreferrer" class="ms-2 text-xs font-normal text-indigo-600 hover:underline">video</a>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $exercise->muscle_group_label }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $exercise->equipment ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $exercise->scheduled_exercises_count }}</td>
                            <td class="px-4 py-3">
                                @if ($exercise->is_active)
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                    @can('update', $exercise)
                                        <a href="{{ route('admin.exercises.edit', $exercise) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $exercise)
                                        <form method="POST" action="{{ route('admin.exercises.destroy', $exercise) }}" onsubmit="return confirm('Delete {{ addslashes($exercise->name) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No exercises found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($exercises->hasPages())
            <div class="border-t border-gray-100 p-4">{{ $exercises->links() }}</div>
        @endif
    </div>
</x-app-layout>
