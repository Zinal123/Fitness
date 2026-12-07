@php
    $today = \App\Models\ScheduledExercise::today();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.index') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Customers</a>
            <h1 class="text-xl font-semibold text-gray-800 truncate">{{ $customer->name }}'s schedule</h1>
        </div>
    </x-slot>

    @can('fitness_profiles.view')
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-4 shadow-sm">
            <p class="text-sm text-gray-600">
                @if ($customer->fitnessProfile?->goal_label)
                    Goal: <strong>{{ $customer->fitnessProfile->goal_label }}</strong>
                    @if ($customer->fitnessProfile->experience_label) · {{ \Illuminate\Support\Str::before($customer->fitnessProfile->experience_label, ' (') }} @endif
                    @if ($customer->fitnessProfile->limitation_labels) · plan around: {{ implode(', ', array_map('strtolower', $customer->fitnessProfile->limitation_labels)) }} @endif
                @else
                    No goals or requirements recorded yet.
                @endif
                @can('attendance.view')
                    @php
                        $lastVisit = $customer->attendances()->latest('checked_in_at')->first();
                    @endphp
                    <span class="block text-xs text-gray-500">
                        Last gym visit: {{ $lastVisit ? $lastVisit->checked_in_at->diffForHumans().' ('.$lastVisit->checked_in_at->format('d M, H:i').')' : 'none recorded' }}
                    </span>
                @endcan
            </p>
            <div class="flex gap-2">
                @can('fitness_profiles.edit')
                    <a href="{{ route('admin.schedules.profile.edit', $customer) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Edit requirements</a>
                @endcan
                @can('client_progress.view')
                    <a href="{{ route('admin.schedules.progress', $customer) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">View progress</a>
                @endcan
                @can('attendance.view')
                    <a href="{{ route('admin.schedules.attendance', $customer) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">View visits</a>
                @endcan
                @can('diet_plans.view')
                    <a href="{{ route('admin.schedules.diet.show', $customer) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Diet plan</a>
                @endcan
                @can('client_messages.view')
                    <a href="{{ route('admin.schedules.messages.index', $customer) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Message</a>
                @endcan
                <a href="{{ route('admin.schedules.suggestions', $customer) }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Suggest exercises</a>
            </div>
        </div>
    @endcan

    @if ($notes !== null)
        <section class="mb-6 rounded-lg bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                <h2 class="font-semibold text-gray-800">Notes <span class="text-sm font-normal text-gray-500">(staff only)</span></h2>
                <span class="flex items-center gap-4 text-sm">
                    @can('client_notes.create')
                        <a href="{{ route('admin.schedules.notes.index', $customer) }}#body" class="text-indigo-600 hover:underline">Add a note</a>
                    @endcan
                    <a href="{{ route('admin.schedules.notes.index', $customer) }}" class="text-gray-600 hover:underline">All notes ({{ $noteCount }})</a>
                </span>
            </div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($notes as $note)
                    <li class="px-5 py-3">
                        <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                            <span class="rounded-full px-2 py-0.5 font-medium {{ $note->type === 'injury' ? 'bg-red-100 text-red-700' : ($note->type === 'goal' ? 'bg-green-100 text-green-700' : ($note->type === 'session' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-700')) }}">{{ $note->type_label }}</span>
                            {{ $note->noted_on->format('d M Y') }} &middot; {{ $note->author?->name ?? 'a former staff member' }}
                        </p>
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ \Illuminate\Support\Str::limit($note->body, 240) }}</p>
                    </li>
                @empty
                    <li class="px-5 py-4 text-gray-500">No notes about {{ $customer->name }} yet.</li>
                @endforelse
            </ul>
        </section>
    @endif

    @if ($week['total'])
        <div class="mb-6 rounded-lg bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-gray-800">Progress this week ({{ $progress->start->format('d M') }} – {{ $progress->end->format('d M') }})</span>
                <span class="text-gray-600">{{ $week['done'] }} of {{ $week['total'] }} done · {{ $week['percent'] }}%</span>
            </div>
            <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-gray-100">
                <div class="h-full rounded-full bg-green-500" style="width: {{ $week['percent'] }}%"></div>
            </div>
        </div>
    @endif

    @can('schedules.create')
        @include('admin.schedules._reuse')
    @endcan

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Assign form --}}
        @can('schedules.create')
            <div class="xl:col-span-1">
                <form method="POST" action="{{ route('admin.schedules.items.store', $customer) }}"
                      x-data="{ days: @js(array_map('intval', old('days', []))), set(list) { this.days = list } }"
                      class="space-y-4 rounded-lg bg-white p-6 shadow-sm xl:sticky xl:top-24">
                    @csrf
                    <h2 class="font-semibold text-gray-800">Assign an exercise</h2>

                    @if ($exercises->isEmpty())
                        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                            The exercise library is empty or all exercises are inactive.
                            @can('exercises.create')
                                <a href="{{ route('admin.exercises.create') }}" class="font-medium underline">Add one</a>.
                            @endcan
                        </p>
                    @endif

                    @include('admin.schedules._fields')

                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium text-gray-700">Days</p>
                            <div class="flex gap-3 text-xs text-indigo-600">
                                <button type="button" @click="set([1,2,3,4,5])" class="hover:underline">Mon–Fri</button>
                                <button type="button" @click="set([1,2,3,4,5,6,7])" class="hover:underline">Every day</button>
                                <button type="button" @click="set([])" class="hover:underline">Clear</button>
                            </div>
                        </div>
                        <div class="mt-2 grid grid-cols-4 gap-2">
                            @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                                <label class="flex cursor-pointer items-center justify-center rounded-md border px-2 py-2 text-xs font-medium transition"
                                       :class="days.includes({{ $number }}) ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'">
                                    <input type="checkbox" name="days[]" value="{{ $number }}" x-model.number="days" class="sr-only">
                                    {{ substr($name, 0, 3) }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('days')" class="mt-2" />
                        <x-input-error :messages="$errors->get('days.*')" class="mt-2" />
                    </div>

                    <x-primary-button class="w-full justify-center" :disabled="$exercises->isEmpty()">Add to schedule</x-primary-button>
                </form>
            </div>
        @endcan

        {{-- Weekly board --}}
        <div class="@can('schedules.create') xl:col-span-2 @else xl:col-span-3 @endcan">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                    @php($items = $byDay->get($number, collect()))
                    @php($theirs = $ownByDay->get($number, collect()))
                    <section id="day-{{ $number }}" class="scroll-mt-24 rounded-lg bg-white shadow-sm {{ $number === $today ? 'ring-2 ring-indigo-500' : '' }}">
                        <header class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                            <h3 class="font-semibold text-gray-800">{{ $name }}</h3>
                            <div class="flex items-center gap-2">
                                @if ($number === $today)
                                    <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-700">Today</span>
                                @endif
                                <span class="text-xs text-gray-500">{{ $items->count() }} {{ str('exercise')->plural($items->count()) }}@if ($theirs->isNotEmpty()) + {{ $theirs->count() }} own @endif</span>
                            </div>
                        </header>

                        <ul class="divide-y divide-gray-100">
                            @forelse ($items as $item)
                                <li class="px-4 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        {{-- Order in the routine: 1 = first exercise of the day --}}
                                        <div class="flex shrink-0 flex-col items-center gap-0.5">
                                            @can('schedules.edit')
                                                <form method="POST" action="{{ route('admin.schedules.items.move', [$customer, $item]) }}">
                                                    @csrf <input type="hidden" name="direction" value="up">
                                                    <button @disabled($loop->first) class="rounded p-0.5 text-gray-500 hover:bg-gray-100 hover:text-gray-700 disabled:cursor-not-allowed disabled:opacity-30" title="Move earlier" aria-label="Move {{ $item->exercise->name }} earlier">&#9650;</button>
                                                </form>
                                            @endcan
                                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-indigo-50 text-xs font-bold text-indigo-600" title="Exercise {{ $loop->iteration }} of {{ $loop->count }}">{{ $loop->iteration }}</span>
                                            @can('schedules.edit')
                                                <form method="POST" action="{{ route('admin.schedules.items.move', [$customer, $item]) }}">
                                                    @csrf <input type="hidden" name="direction" value="down">
                                                    <button @disabled($loop->last) class="rounded p-0.5 text-gray-500 hover:bg-gray-100 hover:text-gray-700 disabled:cursor-not-allowed disabled:opacity-30" title="Move later" aria-label="Move {{ $item->exercise->name }} later">&#9660;</button>
                                                </form>
                                            @endcan
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-medium text-gray-900">
                                                {{ $item->exercise->name }}
                                                @if ($progress->isDone($item))
                                                    <span class="ms-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700" title="Ticked off by the customer">&#10003; Done</span>
                                                @endif
                                            </p>
                                            <p class="text-sm text-gray-600">
                                                {{ $item->prescription }}@if ($item->rest_seconds) · rest {{ $item->rest_seconds }}s @endif
                                            </p>
                                            @if ($item->notes)
                                                <p class="mt-1 text-xs italic text-gray-500">{{ $item->notes }}</p>
                                            @endif
                                        </div>
                                        <div class="flex shrink-0 items-center gap-3 text-sm">
                                            @can('schedules.edit')
                                                <a href="{{ route('admin.schedules.items.edit', [$customer, $item]) }}" class="text-indigo-600 hover:underline">Edit</a>
                                            @endcan
                                            @can('schedules.delete')
                                                <form method="POST" action="{{ route('admin.schedules.items.destroy', [$customer, $item]) }}" onsubmit="return confirm('Remove {{ addslashes($item->exercise->name) }} from {{ $name }}?')">
                                                    @csrf @method('DELETE')
                                                    <button class="text-red-600 hover:underline">Remove</button>
                                                </form>
                                            @endcan
                                        </div>
                                    </div>
                                </li>
                            @empty
                                @if ($theirs->isEmpty())
                                    <li class="px-4 py-6 text-center text-sm text-gray-500">Rest day</li>
                                @endif
                            @endforelse
                        </ul>

                        @if ($theirs->isNotEmpty())
                            <div class="rounded-b-lg border-t border-dashed border-gray-200 bg-gray-50 px-4 py-3">
                                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Added by the client (read-only)</p>
                                <ul class="mt-1 divide-y divide-gray-200">
                                    @foreach ($theirs as $item)
                                        <li class="py-2">
                                            <p class="text-sm font-medium text-gray-900">
                                                {{ $item->exercise->name }}
                                                @if ($progress->isDone($item))
                                                    <span class="ms-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700" title="Ticked off by the customer">&#10003; Done</span>
                                                @endif
                                            </p>
                                            <p class="text-sm text-gray-600">{{ $item->prescription }}@if ($item->rest_seconds) · rest {{ $item->rest_seconds }}s @endif</p>
                                            @if ($item->notes)
                                                <p class="mt-1 text-xs italic text-gray-500">{{ $item->notes }}</p>
                                            @endif
                                            @if (! empty($cautions[$item->id]))
                                                <p class="mt-1 rounded-md bg-amber-50 p-2 text-xs text-amber-900"><strong>Check with them:</strong> not advised with {{ implode(', ', $cautions[$item->id]) }}.</p>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
