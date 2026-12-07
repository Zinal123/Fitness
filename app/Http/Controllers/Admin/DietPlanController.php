<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\DietMealRequest;
use App\Models\DietMeal;
use App\Models\DietPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff build a client's weekly diet plan. Routes are guarded by "can:diet_plans.*"; trainers only reach their own clients
 * (any other client answers 404). The plan the member made for themselves is shown read-only.
 */
class DietPlanController extends Controller
{
    use EnsuresManagedCustomer;

    public function show(User $customer): View
    {
        $this->ensureCustomer($customer);

        $plan = $this->trainerPlan($customer);
        $own = $customer->dietPlans()->where('source', DietPlan::MEMBER)->first();

        return view('admin.schedules.diet', [
            'customer' => $customer,
            'plan' => $plan,
            'byDay' => $plan?->mealsByDay() ?? collect(),
            'ownPlan' => $own,
            'ownByDay' => $own?->mealsByDay() ?? collect(),
        ]);
    }

    /** Creates the plan (the first time) or changes its name, daily calorie target and notes. */
    public function savePlan(Request $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'daily_calories' => ['nullable', 'integer', 'between:500,10000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $plan = $this->trainerPlan($customer) ?? new DietPlan(['customer_id' => $customer->id, 'source' => DietPlan::TRAINER]);
        $plan->fill($data + ['created_by' => $plan->created_by ?? $request->user()->id])->save();

        return redirect()->route('admin.schedules.diet.show', $customer)->with('success', 'Diet plan saved.');
    }

    /** Adds a meal on each chosen day. The plan is created on the first meal if it does not exist yet. */
    public function storeMeal(DietMealRequest $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $plan = $this->trainerPlan($customer) ?? DietPlan::create([
            'customer_id' => $customer->id, 'source' => DietPlan::TRAINER, 'created_by' => $request->user()->id, 'name' => 'Diet plan',
        ]);

        $days = array_values(array_unique(array_map('intval', $request->validated('days'))));

        if ($plan->meals()->count() + count($days) > DietPlan::MAX_MEALS) {
            return back()->withInput()->withErrors(['description' => 'A diet plan can hold at most '.DietPlan::MAX_MEALS.' meals.']);
        }

        foreach ($days as $day) {
            $plan->meals()->create($request->safe()->only(['meal_type', 'description', 'calories', 'protein_g', 'carbs_g', 'fat_g']) + ['day_of_week' => $day]);
        }

        return redirect()->route('admin.schedules.diet.show', $customer)->with('success', count($days) > 1 ? 'Meal added to '.count($days).' days.' : 'Meal added.');
    }

    public function editMeal(User $customer, DietMeal $meal): View
    {
        $this->ensureCustomer($customer);
        $this->ensureTrainerMeal($customer, $meal);

        return view('admin.schedules.diet-meal-edit', ['customer' => $customer, 'meal' => $meal]);
    }

    public function updateMeal(DietMealRequest $request, User $customer, DietMeal $meal): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureTrainerMeal($customer, $meal);

        $meal->update($request->validated());

        return redirect()->route('admin.schedules.diet.show', $customer)->with('success', 'Meal updated.');
    }

    public function destroyMeal(User $customer, DietMeal $meal): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureTrainerMeal($customer, $meal);

        $meal->delete();

        return redirect()->route('admin.schedules.diet.show', $customer)->with('success', 'Meal removed.');
    }

    /** Removes the whole staff-written plan (and the member's ticks on its meals). The member's own plan is untouched. */
    public function destroyPlan(User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $this->trainerPlan($customer)?->delete();

        return redirect()->route('admin.schedules.diet.show', $customer)->with('success', 'Diet plan removed.');
    }

    private function trainerPlan(User $customer): ?DietPlan
    {
        return $customer->dietPlans()->where('source', DietPlan::TRAINER)->first();
    }

    /** A meal of another client, or one from the member's own plan, is a 404 here: staff cannot change what the member wrote. */
    private function ensureTrainerMeal(User $customer, DietMeal $meal): void
    {
        $plan = $meal->plan;

        abort_unless($plan && $plan->customer_id === $customer->id && $plan->source === DietPlan::TRAINER, 404);
    }
}
