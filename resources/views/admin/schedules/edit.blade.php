<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; {{ $customer->name }}</a>
            <h1 class="text-xl font-semibold text-gray-800">Edit exercise</h1>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('admin.schedules.items.update', [$customer, $item]) }}" class="max-w-xl space-y-4">
        @csrf @method('PUT')

        <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            @include('admin.schedules._fields')

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label for="day_of_week" value="Day" />
                    <select id="day_of_week" name="day_of_week" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach (\App\Models\ScheduledExercise::DAYS as $number => $name)
                            <option value="{{ $number }}" @selected((int) old('day_of_week', $item->day_of_week) === $number)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('day_of_week')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="position" value="Position in the day" />
                    <input id="position" name="position" type="number" min="1" max="99" value="{{ old('position', $item->sort_order) }}"
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p class="mt-1 text-xs text-gray-500">1 = the first exercise of the day. Too high a number puts it last.</p>
                    <x-input-error :messages="$errors->get('position')" class="mt-2" />
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <x-primary-button>Save changes</x-primary-button>
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
