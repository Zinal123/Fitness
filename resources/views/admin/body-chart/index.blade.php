@php
    $input = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $canCreate = auth()->user()->can('body_chart.create');
    $canEdit = auth()->user()->can('body_chart.edit');
    $canDelete = auth()->user()->can('body_chart.delete');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Body chart</h1>
    </x-slot>

    <div class="space-y-6">
        <p class="max-w-3xl text-sm text-gray-600">
            The body parts of your gym and the muscle groups that belong to each. Exercises and videos are tagged with a muscle group, and the lists
            in the exercise library, the video library and the trainers' suggestions follow this chart. Members see this chart under <em>Exercises by muscle</em>. Hiding a group takes it off their chart and stops it being offered for new exercises and videos; the ones that already use it keep it.
            <em>Cardio</em> and <em>Mobility &amp; stretching</em> are suggested in minutes instead of sets.
        </p>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @foreach ($parts as $part)
            <section class="rounded-lg bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
                    <h2 class="font-semibold text-gray-800">
                        {{ $part->name }}
                        @unless ($part->is_active)<span class="ms-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Hidden</span>@endunless
                    </h2>
                    <div class="flex items-center gap-4 text-sm">
                        @if ($canEdit)
                            <details class="relative">
                                <summary class="cursor-pointer text-indigo-600 hover:underline">Edit</summary>
                                <form method="POST" action="{{ route('admin.body-chart.parts.update', $part) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-md border border-gray-200 bg-gray-50 p-3">
                                    @csrf @method('PUT')
                                    <label class="text-xs text-gray-600">Name <input name="name" value="{{ $part->name }}" maxlength="60" required class="{{ $input }} block"></label>
                                    <label class="text-xs text-gray-600">Position <input name="sort_order" type="number" min="0" max="9999" value="{{ $part->sort_order }}" class="{{ $input }} block w-24"></label>
                                    <label class="flex items-center gap-1 text-xs text-gray-600"><input type="checkbox" name="is_active" value="1" @checked($part->is_active) class="rounded border-gray-300"> Shown</label>
                                    <x-primary-button>Save</x-primary-button>
                                </form>
                            </details>
                        @endif
                        @if ($canDelete)
                            <form method="POST" action="{{ route('admin.body-chart.parts.destroy', $part) }}" onsubmit="return confirm('Delete this body part?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline">Delete</button>
                            </form>
                        @endif
                    </div>
                </div>
                @include('admin.body-chart._muscles', ['groups' => $part->muscleGroups])
            </section>
        @endforeach

        @if ($unassigned->isNotEmpty())
            <section class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Not on a body part</h2>
                @include('admin.body-chart._muscles', ['groups' => $unassigned])
            </section>
        @endif

        @if ($canCreate)
            <div class="grid gap-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('admin.body-chart.parts.store') }}" class="space-y-3 rounded-lg bg-white p-5 shadow-sm">
                    @csrf
                    <h2 class="font-semibold text-gray-800">Add a body part</h2>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="text-xs text-gray-600">Name <input name="name" maxlength="60" required class="{{ $input }} block"></label>
                        <label class="text-xs text-gray-600">Position <input name="sort_order" type="number" min="0" max="9999" value="0" class="{{ $input }} block w-24"></label>
                        <x-primary-button>Add</x-primary-button>
                    </div>
                </form>

                <form method="POST" action="{{ route('admin.body-chart.muscles.store') }}" class="space-y-3 rounded-lg bg-white p-5 shadow-sm">
                    @csrf
                    <h2 class="font-semibold text-gray-800">Add a muscle group</h2>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="text-xs text-gray-600">Name <input name="label" maxlength="60" required class="{{ $input }} block"></label>
                        <label class="text-xs text-gray-600">Body part
                            <select name="body_part_id" class="{{ $input }} block">
                                <option value="">None</option>
                                @foreach ($allParts as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-xs text-gray-600">Position <input name="sort_order" type="number" min="0" max="9999" value="0" class="{{ $input }} block w-24"></label>
                        <x-primary-button>Add</x-primary-button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
