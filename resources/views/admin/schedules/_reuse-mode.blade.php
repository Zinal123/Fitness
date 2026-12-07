{{-- How to put the copied exercises on the schedule. Needs $canReplace. --}}
<fieldset class="space-y-1 text-sm text-gray-700">
    <legend class="sr-only">What to do with the exercises already on the schedule</legend>
    <label class="flex items-center gap-2">
        <input type="radio" name="mode" value="add" checked class="border-gray-300 text-indigo-600 focus:ring-indigo-500">
        Add to what is already there (an exercise already on that day is skipped)
    </label>
    @if ($canReplace)
        <label class="flex items-center gap-2">
            <input type="radio" name="mode" value="replace" class="border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Replace the whole schedule
        </label>
    @endif
    <x-input-error :messages="$errors->get('mode')" class="mt-1" />
</fieldset>
