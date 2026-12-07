{{-- A week of meals, day by day. Expects: $byDay (weekday => meals), $plan (DietPlan), optional $manage (bool) and $customer when managing. --}}
@php
    $manage ??= false;
    $target = $plan->daily_calories ?? null;
@endphp

<div class="space-y-4">
    @foreach (\App\Models\ScheduledExercise::DAYS as $number => $dayName)
        @php
            $meals = $byDay->get($number, collect());
            $kcal = $meals->sum('calories');
        @endphp
        <div>
            <h3 class="flex items-baseline justify-between text-sm font-semibold text-gray-800">
                <span>{{ $dayName }}</span>
                @if ($meals->isNotEmpty() && $kcal > 0)
                    <span class="text-xs font-normal text-gray-500">{{ $kcal }} kcal @if ($target) of {{ $target }} @endif</span>
                @endif
            </h3>
            @if ($meals->isEmpty())
                <p class="mt-1 text-sm text-gray-500">Nothing planned.</p>
            @else
                <ul class="mt-1 divide-y divide-gray-100 rounded-md border border-gray-100 text-sm">
                    @foreach ($meals as $meal)
                        <li class="flex flex-wrap items-start justify-between gap-2 px-3 py-2">
                            <div>
                                <p class="font-medium text-gray-800">{{ $meal->type_label }}</p>
                                <p class="text-gray-700">{{ $meal->description }}</p>
                                @if ($meal->nutrition)
                                    <p class="text-xs text-gray-500">{{ $meal->nutrition }}</p>
                                @endif
                            </div>
                            @if ($manage)
                                <div class="flex items-center gap-3 whitespace-nowrap text-xs">
                                    @can('diet_plans.edit')
                                        <a href="{{ route('admin.schedules.diet.meals.edit', [$customer, $meal]) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('diet_plans.delete')
                                        <form method="POST" action="{{ route('admin.schedules.diet.meals.destroy', [$customer, $meal]) }}" onsubmit="return confirm('Remove this meal?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Remove</button>
                                        </form>
                                    @endcan
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
</div>
