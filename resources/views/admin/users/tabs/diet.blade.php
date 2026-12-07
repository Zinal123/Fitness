{{-- The Diet plan tab of a customer's page. Needs $user, $trainerPlan, $ownPlan. --}}
<div class="space-y-6">
    @foreach ([[$trainerPlan, 'Plan from the gym', true], [$ownPlan, 'Plan the member made themselves', false]] as [$plan, $title, $byGym])
        <div class="rounded-lg bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800">{{ $title }}@if ($plan) <span class="text-sm font-normal text-gray-500">&middot; {{ $plan->name }}</span>@endif</h2>
                @if ($plan && $byGym)
                    @can('diet_plans.edit')
                        <a href="{{ route('admin.schedules.diet.show', $user) }}" class="text-sm text-indigo-600 hover:underline">Open the plan builder</a>
                    @endcan
                @endif
            </div>
            @if ($plan)
                @if ($plan->daily_calories)
                    <p class="mt-1 text-xs text-gray-500">Target {{ $plan->daily_calories }} kcal a day.</p>
                @endif
                <div class="mt-4">
                    @include('partials.diet-week', ['byDay' => $plan->mealsByDay(), 'plan' => $plan])
                </div>
            @else
                <p class="mt-3 text-sm text-gray-500">
                    @if ($byGym) No diet plan from the gym yet.
                        @can('diet_plans.create')
                            <a href="{{ route('admin.schedules.diet.show', $user) }}" class="text-indigo-600 hover:underline">Start one</a>
                        @endcan
                    @else {{ $user->name }} has not made their own plan. @endif
                </p>
            @endif
        </div>
    @endforeach
</div>
