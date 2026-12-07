{{-- Copy a schedule from another client, apply or save a template. Needs $customer, $byDay, $sources, $templates. --}}
@php
    $input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $me = auth()->user();
    $hasSchedule = $byDay->flatten(1)->isNotEmpty();
    $canReplace = $me->can('schedules.delete');
    $confirm = "return this.mode.value !== 'replace' || confirm('Replace the whole schedule of ".addslashes($customer->name)."? The exercises the trainers put on it, and the ticks on them, are removed. What the client added themselves stays.')";
@endphp

<details class="mb-6 rounded-lg bg-white shadow-sm" @if ($errors->has('source_id') || $errors->has('mode') || $errors->has('name')) open @endif>
    <summary class="cursor-pointer px-5 py-3 font-semibold text-gray-800">Copy or reuse a schedule <span class="text-sm font-normal text-gray-500">(from another client, or a saved template)</span></summary>

    <div class="grid gap-6 border-t border-gray-100 p-5 lg:grid-cols-2">
        {{-- Copy from another client --}}
        <form method="POST" action="{{ route('admin.schedules.copy', $customer) }}" onsubmit="{{ $confirm }}" class="space-y-3">
            @csrf
            <h3 class="text-sm font-semibold text-gray-800">Copy from another client</h3>
            @if ($sources->isEmpty())
                <p class="text-sm text-gray-500">None of your other clients has a schedule yet.</p>
            @else
                <div>
                    <select name="source_id" required class="{{ $input }}" aria-label="Client to copy from">
                        <option value="">Choose a client…</option>
                        @foreach ($sources as $source)
                            <option value="{{ $source->id }}" @selected((string) old('source_id') === (string) $source->id)>{{ $source->name }} ({{ $source->scheduled_exercises_count }} {{ str('exercise')->plural($source->scheduled_exercises_count) }})</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('source_id')" class="mt-1" />
                </div>
                @include('admin.schedules._reuse-mode')
                <x-primary-button>Copy schedule</x-primary-button>
            @endif
        </form>

        {{-- Apply a template --}}
        <div class="space-y-3">
            <h3 class="text-sm font-semibold text-gray-800">Apply a template</h3>
            @if ($templates->isEmpty())
                <p class="text-sm text-gray-500">No templates saved yet. Save a good schedule below to reuse it.</p>
            @else
                <form method="POST" x-data="{ action: '' }" :action="action" onsubmit="{{ $confirm }}" class="space-y-3">
                    @csrf
                    <select required class="{{ $input }}" aria-label="Template"
                            @change="action = $event.target.value">
                        <option value="">Choose a template…</option>
                        @foreach ($templates as $template)
                            <option value="{{ route('admin.schedules.templates.apply', [$customer, $template]) }}">{{ $template->name }} ({{ $template->items_count }} {{ str('exercise')->plural($template->items_count) }})</option>
                        @endforeach
                    </select>
                    @include('admin.schedules._reuse-mode')
                    <x-primary-button>Apply template</x-primary-button>
                </form>

                <ul class="divide-y divide-gray-100 rounded-md border border-gray-100 text-sm">
                    @foreach ($templates as $template)
                        <li class="flex items-center justify-between gap-3 px-3 py-2">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-gray-900">{{ $template->name }}</span>
                                <span class="block truncate text-xs text-gray-500">{{ $template->description ?: 'No description' }} · by {{ $template->creator?->name ?? 'a former staff member' }}</span>
                            </span>
                            @can('schedule_templates.delete')
                                @if ($template->created_by === $me->id || $me->can('schedules.all'))
                                    <form method="POST" action="{{ route('admin.schedule-templates.destroy', $template) }}" onsubmit="return confirm('Delete the template {{ addslashes($template->name) }}? Clients keep the schedules they already got from it.')">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-red-600 hover:underline">Delete</button>
                                    </form>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Save this schedule as a template --}}
        @can('schedule_templates.create')
            <form method="POST" action="{{ route('admin.schedules.templates.store', $customer) }}" class="space-y-3 lg:col-span-2 lg:border-t lg:border-gray-100 lg:pt-5">
                @csrf
                <h3 class="text-sm font-semibold text-gray-800">Save {{ $customer->name }}'s schedule as a template</h3>
                @if (! $hasSchedule)
                    <p class="text-sm text-gray-500">There is nothing on the schedule to save yet.</p>
                @else
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <input name="name" type="text" required minlength="2" maxlength="255" value="{{ old('name') }}" placeholder="Template name, e.g. Beginner 3 days" class="{{ $input }}" aria-label="Template name">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <input name="description" type="text" maxlength="500" value="{{ old('description') }}" placeholder="Short description (optional)" class="{{ $input }}" aria-label="Description">
                        </div>
                    </div>
                    <x-secondary-button type="submit">Save as template</x-secondary-button>
                @endif
            </form>
        @endcan
    </div>
</details>
