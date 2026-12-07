{{-- Change, reorder or remove one of the member's own exercises. Needs $item and $ownIds (their ids on this day, in order). --}}
@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $retry = (int) old('item') === $item->id;
    $value = fn (string $field) => $retry ? old($field) : $item->{$field};
@endphp

<div class="mt-3 flex flex-wrap items-start gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-sm">
    <details class="group min-w-0 open:w-full" @if ($retry) open @endif>
        <summary class="cursor-pointer text-indigo-600 hover:underline">Edit</summary>
        <form method="POST" action="{{ route('my-schedule.exercises.update', $item) }}" class="mt-2 space-y-3 rounded-md border border-gray-200 bg-gray-50 p-3">
            @csrf @method('PUT')
            <input type="hidden" name="item" value="{{ $item->id }}">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <label class="block text-xs text-gray-600">Sets <input type="number" name="sets" min="1" max="20" required value="{{ $value('sets') }}" class="{{ $input }}"></label>
                <label class="block text-xs text-gray-600">Reps <input type="number" name="reps" min="1" max="200" value="{{ $value('reps') }}" class="{{ $input }}"></label>
                <label class="block text-xs text-gray-600">Or minutes <input type="number" name="duration_minutes" min="1" max="300" value="{{ $value('duration_minutes') }}" class="{{ $input }}"></label>
                <label class="block text-xs text-gray-600">Rest (sec) <input type="number" name="rest_seconds" min="0" max="600" value="{{ $value('rest_seconds') }}" class="{{ $input }}"></label>
            </div>
            <label class="block text-xs text-gray-600">My note <input name="notes" maxlength="500" value="{{ $value('notes') }}" class="{{ $input }}"></label>
            <x-primary-button>Save</x-primary-button>
        </form>
    </details>

    @if ($ownIds->count() > 1)
        @foreach (['up' => ['Earlier', $ownIds->first()], 'down' => ['Later', $ownIds->last()]] as $direction => [$label, $endId])
            @if ($item->id !== $endId)
                <form method="POST" action="{{ route('my-schedule.exercises.move', $item) }}">
                    @csrf
                    <input type="hidden" name="direction" value="{{ $direction }}">
                    <button class="text-gray-600 hover:underline" aria-label="Move {{ $item->exercise->name }} {{ strtolower($label) }}">{{ $label }}</button>
                </form>
            @endif
        @endforeach
    @endif

    <form method="POST" action="{{ route('my-schedule.exercises.destroy', $item) }}" onsubmit="return confirm('Remove this exercise from your week? Its ticked history goes with it.')">
        @csrf @method('DELETE')
        <button class="text-red-600 hover:underline">Remove</button>
    </form>
</div>
