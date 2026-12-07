{{-- The muscle groups of one body part. Needs $groups, $allParts, $exerciseCounts, $videoCounts, $input, $canEdit, $canDelete. --}}
<ul class="divide-y divide-gray-100 text-sm">
    @forelse ($groups as $group)
        <li class="px-5 py-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="font-medium text-gray-900">{{ $group->label }}</span>
                    @unless ($group->is_active)<span class="ms-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Hidden</span>@endunless
                    <span class="ms-2 text-xs text-gray-500">{{ $exerciseCounts[$group->key] ?? 0 }} exercises, {{ $videoCounts[$group->key] ?? 0 }} videos</span>
                </div>
                <div class="flex items-center gap-4">
                    @if ($canEdit)
                        <details>
                            <summary class="cursor-pointer text-indigo-600 hover:underline">Edit</summary>
                            <form method="POST" action="{{ route('admin.body-chart.muscles.update', $group) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-md border border-gray-200 bg-gray-50 p-3">
                                @csrf @method('PUT')
                                <label class="text-xs text-gray-600">Name <input name="label" value="{{ $group->label }}" maxlength="60" required class="{{ $input }} block"></label>
                                <label class="text-xs text-gray-600">Body part
                                    <select name="body_part_id" class="{{ $input }} block">
                                        <option value="">None</option>
                                        @foreach ($allParts as $p)<option value="{{ $p->id }}" @selected($group->body_part_id === $p->id)>{{ $p->name }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="text-xs text-gray-600">Position <input name="sort_order" type="number" min="0" max="9999" value="{{ $group->sort_order }}" class="{{ $input }} block w-24"></label>
                                <label class="flex items-center gap-1 text-xs text-gray-600"><input type="checkbox" name="is_active" value="1" @checked($group->is_active) class="rounded border-gray-300"> Shown</label>
                                <x-primary-button>Save</x-primary-button>
                            </form>
                        </details>
                    @endif
                    @if ($canDelete && ! $group->is_system)
                        <form method="POST" action="{{ route('admin.body-chart.muscles.destroy', $group) }}" onsubmit="return confirm('Delete this muscle group?')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline">Delete</button>
                        </form>
                    @endif
                </div>
            </div>
        </li>
    @empty
        <li class="px-5 py-4 text-gray-500">No muscle groups yet.</li>
    @endforelse
</ul>
