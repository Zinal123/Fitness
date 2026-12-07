@php
    $days = \App\Models\ScheduledExercise::DAYS;
    $items = $byDay->get($selected, collect());
    $ownIds = $items->where('by_member', true)->pluck('id')->values();
    $isToday = $selected === $today;
    $dayDone = $progress->doneIn($items);
    // On today's page, the first exercise (in the trainer's order) that is not ticked yet.
    $nextItem = $selected === $today ? $items->first(fn ($i) => ! $progress->isDone($i)) : null;
    // Dates of this week's days, so past days can show "done" / "missed".
    $dateOf = fn (int $day) => \App\Models\ScheduledExercise::dateInWeek($day);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My schedule</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if ($needsProfile)
            <p class="rounded-lg bg-indigo-50 p-4 text-sm text-indigo-900">
                Tell us your goal and any injuries so your trainer can tailor your plan.
                <a href="{{ route('my-fitness') }}" class="font-semibold underline">Complete my fitness profile</a>
            </p>
        @endif

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($week['total'] === 0 && ! $canBuild)
            <div class="rounded-lg bg-white p-10 text-center shadow-sm">
                <p class="text-lg font-semibold text-gray-800">No workouts assigned yet</p>
                <p class="mt-1 text-sm text-gray-500">Your trainer hasn't built your schedule yet. Once they do, your exercises will show up here day by day.</p>
            </div>
        @else
            @if ($week['total'] === 0)
                <p class="rounded-lg bg-white p-5 text-sm text-gray-600 shadow-sm"><strong class="text-gray-800">No workouts assigned yet.</strong> Your trainer's plan will show up here. You can also add your own exercises below.</p>
            @else
            {{-- Week progress --}}
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium text-gray-800">This week</span>
                    <span class="text-gray-600">{{ $week['done'] }} of {{ $week['total'] }} exercises done</span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $week['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-green-500 transition-all" style="width: {{ $week['percent'] }}%"></div>
                </div>
            </div>

            @endif

            {{-- Day tabs --}}
            <nav class="grid grid-cols-7 gap-1 sm:gap-2" aria-label="Days of the week">
                @foreach ($days as $number => $name)
                    @php
                        $dayItems = $byDay->get($number, collect());
                        $count = $dayItems->count();
                        $done = $progress->doneIn($dayItems);
                        $complete = $count > 0 && $done === $count;
                    @endphp
                    <a href="{{ route('my-schedule', ['day' => $number]) }}"
                       @if ($number === $selected) aria-current="page" @endif
                       class="flex flex-col items-center rounded-lg border px-1 py-2 text-center transition sm:px-3
                              {{ $number === $selected ? 'border-indigo-600 bg-indigo-600 text-white shadow' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' }}">
                        <span class="text-xs font-semibold sm:text-sm">{{ substr($name, 0, 3) }}</span>
                        <span class="mt-0.5 text-[10px] sm:text-xs {{ $number === $selected ? 'text-indigo-100' : ($complete ? 'font-semibold text-green-600' : 'text-gray-500') }}">
                            @if ($count === 0) Rest
                            @elseif ($complete) &#10003; Done
                            @else {{ $done }}/{{ $count }}
                            @endif
                        </span>
                        @if ($number === $today)
                            <span class="mt-1 h-1.5 w-1.5 rounded-full {{ $number === $selected ? 'bg-white' : 'bg-indigo-600' }}" title="Today"></span>
                        @endif
                    </a>
                @endforeach
            </nav>

            {{-- Selected day --}}
            <section>
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-gray-800">
                        {{ $days[$selected] }}
                        @if ($isToday)
                            <span class="ms-2 rounded-full bg-indigo-100 px-2 py-0.5 align-middle text-xs font-medium text-indigo-700">Today</span>
                        @endif
                        @if ($items->isNotEmpty())
                            <span class="ms-2 text-sm font-normal text-gray-500">{{ $dayDone }} of {{ $items->count() }} done</span>
                        @endif
                    </h2>
                    @if (! $isToday)
                        <a href="{{ route('my-schedule') }}" class="text-sm text-indigo-600 hover:underline">Back to today</a>
                    @endif
                </div>

                @if ($items->isNotEmpty() && $dayDone === $items->count() && $isToday)
                    <div class="mb-3 rounded-lg border border-green-200 bg-green-50 p-4 text-sm font-medium text-green-800">
                        Workout complete. Great job today!
                    </div>
                @endif

                @if ($cycle)
                    <div class="mb-3 rounded-lg p-4 text-sm {{ $cycle['phase']->color() }}">
                        <p class="font-semibold">Cycle: {{ $cycle['phase']->label() }} (day {{ $cycle['day'] }})</p>
                        <p class="mt-1">{{ $cycle['phase']->tip() }}</p>
                        <p class="mt-1 text-xs font-medium">Focus: {{ $cycle['phase']->focus() }}</p>
                    </div>
                @endif

                @if ($items->count() > 1)
                    <p class="mb-3 text-sm text-gray-600">Do these in order: start with <strong>exercise 1</strong>, then 2, and so on.</p>
                @endif

                @forelse ($items as $item)
                    @php
                        $isDone = $progress->isDone($item);
                        $isPast = $dateOf($selected)->lt(now()->startOfDay());
                        $isNext = $nextItem && $nextItem->id === $item->id;
                    @endphp
                    <article class="mb-3 rounded-lg bg-white p-5 shadow-sm {{ $isDone ? 'ring-1 ring-green-200' : ($isNext ? 'ring-2 ring-indigo-500' : '') }}">
                        <div class="flex items-start gap-4">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $isDone ? 'bg-green-100 text-green-700' : ($isNext ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-600') }}" aria-label="Exercise {{ $loop->iteration }}">
                                {{ $loop->iteration }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-medium uppercase tracking-wide {{ $isNext ? 'text-indigo-600' : 'text-gray-500' }}">
                                    Exercise {{ $loop->iteration }} of {{ $loop->count }}
                                    @if ($isNext)
                                        <span class="ms-1 rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-semibold text-white">Up next</span>
                                    @endif
                                </p>
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <h3 class="font-semibold text-gray-900 {{ $isDone ? 'line-through decoration-green-400' : '' }}">{{ $item->exercise->name }}</h3>
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $item->exercise->muscle_group_label }}</span>
                                    @if ($item->by_member)
                                        <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">Added by me</span>
                                    @endif
                                </div>

                                <div class="mt-2 flex flex-wrap gap-2 text-sm">
                                    <span class="rounded-md bg-indigo-50 px-2.5 py-1 font-medium text-indigo-700">{{ $item->prescription }}</span>
                                    @if ($item->rest_seconds)
                                        <span class="rounded-md bg-gray-100 px-2.5 py-1 text-gray-700">Rest {{ $item->rest_seconds }}s</span>
                                    @endif
                                    @if ($item->exercise->equipment)
                                        <span class="rounded-md bg-gray-100 px-2.5 py-1 text-gray-700">{{ $item->exercise->equipment }}</span>
                                    @endif
                                </div>

                                @if ($cycle && $cycle['phase']->softensHardWork() && $item->exercise->intensity === 'high')
                                    <p class="mt-3 rounded-md bg-violet-50 p-3 text-sm text-violet-900">
                                        This is a hard exercise. If your energy is low today, lower the weight or do fewer sets. That's perfectly fine.
                                    </p>
                                @endif

                                @if ($item->notes)
                                    <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900"><span class="font-medium">{{ $item->by_member ? 'My note:' : 'Trainer note:' }}</span> {{ $item->notes }}</p>
                                @endif

                                @if ($item->by_member && isset($cautions[$item->exercise_id]))
                                    <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900"><strong>Take care.</strong> Not advised with: {{ implode(', ', $cautions[$item->exercise_id]) }}. Ask a trainer before you try it.</p>
                                @endif

                                @if ($item->exercise->description)
                                    <details class="mt-3 text-sm text-gray-600">
                                        <summary class="cursor-pointer font-medium text-gray-700">How to do it</summary>
                                        <p class="mt-2 whitespace-pre-line">{{ $item->exercise->description }}</p>
                                    </details>
                                @endif

                                <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500">
                                    @if ($item->exercise->video_url)
                                        <a href="{{ $item->exercise->video_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-indigo-600 hover:underline">Watch video</a>
                                    @endif
                                    @if ($item->trainer)
                                        <span>Assigned by {{ $item->trainer->name }}</span>
                                    @endif
                                </div>

                                @if ($item->by_member && $canBuild)
                                    @include('partials.my-workout-controls')
                                @endif
                            </div>

                            {{-- Tick-off: today only. Other days show the result read-only. --}}
                            <div class="shrink-0 text-right">
                                @if ($isToday && $canComplete)
                                    @if ($isDone)
                                        <form method="POST" action="{{ route('my-schedule.undo', $item) }}">
                                            @csrf @method('DELETE')
                                            <button class="rounded-md bg-green-100 px-3 py-2 text-xs font-semibold text-green-800 hover:bg-green-200" title="Click to undo">&#10003; Done</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('my-schedule.complete', $item) }}">
                                            @csrf
                                            <button class="rounded-md bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-500">Mark done</button>
                                        </form>
                                    @endif
                                @elseif ($isDone)
                                    <span class="rounded-md bg-green-100 px-3 py-2 text-xs font-semibold text-green-800">&#10003; Done</span>
                                @elseif ($isPast)
                                    <span class="rounded-md bg-gray-100 px-3 py-2 text-xs font-medium text-gray-500">Missed</span>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-lg bg-white p-10 text-center shadow-sm">
                        <p class="font-semibold text-gray-800">Rest day</p>
                        <p class="mt-1 text-sm text-gray-500">Nothing scheduled for {{ $days[$selected] }}. Recover, hydrate and sleep well.</p>
                    </div>
                @endforelse
            </section>

            @if ($canBuild)
                @include('partials.my-workout-add')
            @endif
        @endif
    </div>
</x-app-layout>
