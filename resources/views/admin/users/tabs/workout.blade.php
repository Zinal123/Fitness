<div class="rounded-lg bg-white p-6 shadow-sm">
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-semibold text-gray-800">Workout plan <span class="text-sm font-normal text-gray-500">(repeats every week)</span></h2>
        <a href="{{ route('admin.schedules.show', $user) }}" class="text-sm text-indigo-600 hover:underline">Open the schedule</a>
    </div>

    @foreach (\App\Models\ScheduledExercise::DAYS as $isoDay => $dayName)
        @if ($plan->has($isoDay))
            <h3 class="mt-5 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $dayName }}</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($plan[$isoDay] as $item)
                    <li class="flex items-baseline justify-between gap-4 py-2">
                        <span class="font-medium text-gray-900">{{ $item->exercise->name }}@if ($item->by_member) <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">added by them</span>@endif</span>
                        <span class="whitespace-nowrap tabular-nums text-gray-600">{{ $item->prescription }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endforeach

    @if ($plan->isEmpty())
        <p class="mt-3 text-sm text-gray-500">{{ $user->name }} has no workout plan yet.</p>
    @endif
</div>
