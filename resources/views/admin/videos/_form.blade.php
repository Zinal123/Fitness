{{-- Shared by create and edit. Expects: $action, $exercises, optional $video --}}
@php
    $editing = isset($video);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $maxMb = (int) config('gym.videos.max_mb');
    $seconds = $editing ? $video->duration_seconds : 0;
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="max-w-2xl space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="title" value="Title" />
            <input id="title" name="title" type="text" value="{{ old('title', $video->title ?? '') }}" required maxlength="255" class="{{ $input }}">
            <x-input-error :messages="$errors->get('title')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="description" value="Description" />
            <textarea id="description" name="description" rows="3" maxlength="2000" class="{{ $input }}">{{ old('description', $video->description ?? '') }}</textarea>
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="category" value="Category (muscle group)" />
                <select id="category" name="category" required class="{{ $input }}">
                    <option value="">Choose…</option>
                    @foreach (\App\Models\MuscleGroup::options([$video->category ?? null]) as $value => $label)
                        <option value="{{ $value }}" @selected(old('category', $video->category ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('category')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="difficulty" value="Difficulty" />
                <select id="difficulty" name="difficulty" required class="{{ $input }}">
                    @foreach (\App\Models\Exercise::DIFFICULTIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('difficulty', $video->difficulty ?? 'beginner') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('difficulty')" class="mt-2" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="duration_minutes" value="Length" />
                <div class="mt-1 flex items-center gap-2">
                    <input id="duration_minutes" name="duration_minutes" type="number" min="0" max="600" required value="{{ old('duration_minutes', intdiv($seconds, 60)) }}" class="block w-24 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="Minutes">
                    <span class="text-sm text-gray-500">min</span>
                    <input id="duration_seconds" name="duration_seconds" type="number" min="0" max="59" required value="{{ old('duration_seconds', $seconds % 60) }}" class="block w-24 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="Seconds">
                    <span class="text-sm text-gray-500">sec</span>
                </div>
                <x-input-error :messages="$errors->get('duration_minutes')" class="mt-2" />
                <x-input-error :messages="$errors->get('duration_seconds')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="exercise_id" value="Shows this exercise (optional)" />
                <select id="exercise_id" name="exercise_id" class="{{ $input }}">
                    <option value="">None</option>
                    @foreach ($exercises as $exercise)
                        <option value="{{ $exercise->id }}" @selected((string) old('exercise_id', $video->exercise_id ?? '') === (string) $exercise->id)>{{ $exercise->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('exercise_id')" class="mt-2" />
            </div>
        </div>
    </div>

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="video" :value="$editing ? 'Replace the video file (optional)' : 'Video file'" />
            <input id="video" name="video" type="file" accept=".mp4,.webm,.mov,video/mp4,video/webm,video/quicktime" @required(! $editing) class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
            <p class="mt-1 text-xs text-gray-500">MP4, WebM or MOV, up to {{ $maxMb }} MB.@if ($editing) Now: {{ $video->size_label }}.@endif</p>
            <x-input-error :messages="$errors->get('video')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="thumbnail" value="Thumbnail picture (optional)" />
            @if ($editing && $video->thumbnail_url)
                <div class="mt-2 flex items-center gap-4">
                    <img src="{{ $video->thumbnail_url }}" alt="" class="h-20 w-36 rounded-md object-cover">
                    <label class="flex items-center gap-2 text-sm text-gray-600">
                        <input type="checkbox" name="remove_thumbnail" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"> Remove it
                    </label>
                </div>
            @endif
            <input id="thumbnail" name="thumbnail" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-2 block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
            <p class="mt-1 text-xs text-gray-500">JPG, PNG or WebP, up to {{ (int) config('gym.videos.thumbnail_max_mb') }} MB. Shown in the list.</p>
            <x-input-error :messages="$errors->get('thumbnail')" class="mt-2" />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Upload video' }}</x-primary-button>
        <a href="{{ $editing ? route('admin.videos.show', $video) : route('admin.videos.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        @unless ($editing)
            <span class="text-xs text-gray-500">New videos stay hidden from members until published.</span>
        @endunless
    </div>
</form>
