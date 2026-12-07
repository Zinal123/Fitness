<?php

namespace App\Http\Controllers;

use App\Http\Requests\DietMealRequest;
use App\Models\DietMeal;
use App\Models\DietMealCompletion;
use App\Models\DietPlan;
use App\Models\ScheduledExercise;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: my diet. The plan my trainer wrote (read-only, with tick-off for today's meals) and
 * a plan I make myself (add and remove meals). A customer only ever sees and changes their own rows.
 */
class MyDietController extends Controller
{
    private const OWN_NAME = 'My own plan';

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = ScheduledExercise::today();
        $selected = (int) $request->query('day', $today);
        $selected = array_key_exists($selected, ScheduledExercise::DAYS) ? $selected : $today;

        $plans = $user->dietPlans()->with('meals')->get()->keyBy('source');
        $trainerPlan = $plans->get(DietPlan::TRAINER);
        $ownPlan = $plans->get(DietPlan::MEMBER);

        $byDay = fn (?DietPlan $plan) => $plan?->mealsByDay() ?? collect();
        $trainerDays = $byDay($trainerPlan);
        $ownDays = $byDay($ownPlan);

        // Meals ticked today (only today's meals can be ticked).
        $doneToday = DietMealCompletion::where('customer_id', $user->id)->whereDate('completed_on', now()->toDateString())->pluck('diet_meal_id')->all();

        return view('my-diet', [
            'trainerPlan' => $trainerPlan,
            'ownPlan' => $ownPlan,
            'trainerDays' => $trainerDays,
            'ownDays' => $ownDays,
            'today' => $today,
            'selected' => $selected,
            'doneToday' => $doneToday,
            'canEdit' => $user->can('my_diet.edit'),
            'canComplete' => $user->can('my_diet.complete'),
        ]);
    }

    /** Adds a meal to my own plan (the plan is created on the first meal). */
    public function storeMeal(DietMealRequest $request): RedirectResponse
    {
        $user = $request->user();

        $plan = $user->dietPlans()->where('source', DietPlan::MEMBER)->first()
            ?? DietPlan::create(['customer_id' => $user->id, 'source' => DietPlan::MEMBER, 'created_by' => $user->id, 'name' => self::OWN_NAME]);

        $days = array_values(array_unique(array_map('intval', $request->validated('days'))));

        if ($plan->meals()->count() + count($days) > DietPlan::MAX_MEALS) {
            return back()->withInput()->withErrors(['description' => 'A diet plan can hold at most '.DietPlan::MAX_MEALS.' meals.']);
        }

        foreach ($days as $day) {
            $plan->meals()->create($request->safe()->only(['meal_type', 'description', 'calories', 'protein_g', 'carbs_g', 'fat_g']) + ['day_of_week' => $day]);
        }

        return redirect()->route('my-diet', ['day' => $days[0]])->with('success', 'Meal added to your plan.');
    }

    /** Removes a meal from my own plan. A meal of the trainer's plan (or of anyone else) is a 404. */
    public function destroyMeal(Request $request, DietMeal $meal): RedirectResponse
    {
        abort_unless($this->isMine($request, $meal, DietPlan::MEMBER), 404);

        $day = $meal->day_of_week;
        $meal->delete();

        return redirect()->route('my-diet', ['day' => $day])->with('success', 'Meal removed.');
    }

    /** Tick a meal off. Only today's meals, only your own plans. Idempotent. */
    public function complete(Request $request, DietMeal $meal): RedirectResponse
    {
        abort_unless($this->isMine($request, $meal), 404);

        if ($blocked = $this->onlyToday($meal)) {
            return $blocked;
        }

        DietMealCompletion::firstOrCreate(
            ['diet_meal_id' => $meal->id, 'completed_on' => now()->toDateString()],
            ['customer_id' => $request->user()->id],
        );

        return redirect()->route('my-diet', ['day' => $meal->day_of_week]);
    }

    public function undo(Request $request, DietMeal $meal): RedirectResponse
    {
        abort_unless($this->isMine($request, $meal), 404);

        if ($blocked = $this->onlyToday($meal)) {
            return $blocked;
        }

        DietMealCompletion::where('diet_meal_id', $meal->id)->whereDate('completed_on', now()->toDateString())->delete();

        return redirect()->route('my-diet', ['day' => $meal->day_of_week]);
    }

    private function isMine(Request $request, DietMeal $meal, ?string $source = null): bool
    {
        $plan = $meal->plan;

        return $plan !== null && $plan->customer_id === $request->user()->id && ($source === null || $plan->source === $source);
    }

    private function onlyToday(DietMeal $meal): ?RedirectResponse
    {
        if ($meal->day_of_week !== ScheduledExercise::today()) {
            return redirect()->route('my-diet', ['day' => $meal->day_of_week])->with('error', "You can only tick off today's meals.");
        }

        return null;
    }
}
