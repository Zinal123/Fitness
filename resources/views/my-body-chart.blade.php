<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Body chart</h1>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-6">
        <p class="text-sm text-gray-600">Tap a muscle on the drawing, or pick it from the list, to see its exercises.</p>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="flex items-start justify-center gap-4 rounded-lg bg-white p-4 shadow-sm">
                @include('partials.body-figure', ['side' => 'front'])
                @include('partials.body-figure', ['side' => 'back'])
            </div>

            <nav class="space-y-4 rounded-lg bg-white p-5 shadow-sm" aria-label="Muscle groups">
                @forelse ($groups as $part => $muscles)
                    <div>
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $part }}</h2>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($muscles as $key => $name)
                                <li>
                                    <a href="{{ route('my-body-chart', ['muscle' => $key]) }}#muscle" @if ($selected === $key) aria-current="page" @endif
                                       class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm {{ $selected === $key ? 'border-indigo-600 bg-indigo-600 font-medium text-white' : 'border-gray-200 text-gray-700 hover:bg-gray-50' }}">
                                        {{ $name }}
                                        <span class="text-xs {{ $selected === $key ? 'text-indigo-100' : 'text-gray-500' }}" title="Exercises">{{ $exerciseCounts[$key] ?? 0 }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">The gym has not set up its body chart yet.</p>
                @endforelse
            </nav>
        </div>

        @if ($selected)
            <section id="muscle" class="scroll-mt-4 space-y-4">
                <h2 class="text-lg font-semibold text-gray-800">{{ $options[$selected] }}</h2>

                @if (! $hasLimitations)
                    @can('my_fitness.view')
                        <p class="rounded-lg bg-indigo-50 p-4 text-sm text-indigo-900">
                            Have an injury or health condition? <a href="{{ route('my-fitness') }}" class="font-semibold underline">Add it to your fitness profile</a> and exercises to take care with are marked here.
                        </p>
                    @endcan
                @endif

                <p class="text-xs text-gray-500">This is the gym's exercise list, not a plan or medical advice. If something hurts, stop and ask a trainer.</p>

                <div class="grid gap-3 md:grid-cols-2">
                    @forelse ($exercises as $row)
                        @php($exercise = $row['exercise'])
                        <article class="rounded-lg bg-white p-5 shadow-sm {{ $row['cautions'] ? 'ring-1 ring-amber-300' : '' }}">
                            <h3 class="font-semibold text-gray-900">{{ $exercise->name }}</h3>
                            <div class="mt-2 flex flex-wrap gap-2 text-xs">
                                <span class="rounded-md bg-indigo-50 px-2 py-1 font-medium text-indigo-700">{{ \App\Models\Exercise::DIFFICULTIES[$exercise->difficulty] ?? ucfirst((string) $exercise->difficulty) }}</span>
                                <span class="rounded-md bg-gray-100 px-2 py-1 text-gray-700">{{ ucfirst((string) $exercise->intensity) }} intensity</span>
                                @if ($exercise->equipment)
                                    <span class="rounded-md bg-gray-100 px-2 py-1 text-gray-700">{{ $exercise->equipment }}</span>
                                @endif
                            </div>

                            @if ($row['cautions'])
                                <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
                                    <strong>Take care.</strong> Not advised with: {{ implode(', ', $row['cautions']) }}. Ask a trainer before you try it.
                                </p>
                            @endif

                            @if ($exercise->description)
                                <details class="mt-3 text-sm text-gray-600">
                                    <summary class="cursor-pointer font-medium text-gray-700">How to do it</summary>
                                    <p class="mt-2 whitespace-pre-line">{{ $exercise->description }}</p>
                                </details>
                            @endif

                            @if (auth()->user()->can('my_schedule.view') && auth()->user()->can('my_schedule.edit'))
                                <p class="mt-3 text-sm"><a href="{{ route('my-schedule', ['add' => $exercise->id]) }}#add" class="font-semibold text-indigo-600 hover:underline">Add to my week<span class="sr-only">: {{ $exercise->name }}</span></a></p>
                            @endif

                            @if ($exercise->video_url)
                                <p class="mt-3 text-xs"><a href="{{ $exercise->video_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-indigo-600 hover:underline">Watch video<span class="sr-only"> of {{ $exercise->name }} (opens in a new tab)</span></a></p>
                            @endif
                        </article>
                    @empty
                        <p class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm md:col-span-2">No exercises for this muscle yet.</p>
                    @endforelse
                </div>

                @if ($videos->isNotEmpty())
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold text-gray-800">Videos</h3>
                            @if ($videoTotal > $videos->count())
                                <a href="{{ route('my-videos', ['category' => $selected]) }}" class="text-sm text-indigo-600 hover:underline">See all {{ $videoTotal }} videos</a>
                            @endif
                        </div>
                        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($videos as $video)
                                <li class="rounded-lg bg-white p-4 shadow-sm">
                                    <a href="{{ route('my-videos.show', $video) }}" class="font-medium text-indigo-700 hover:underline">{{ $video->title }}</a>
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ $video->difficulty_label }} &middot; {{ $video->duration_label }}
                                        @if ($video->watched) &middot; <span class="font-medium text-green-700">Watched</span> @endif
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
