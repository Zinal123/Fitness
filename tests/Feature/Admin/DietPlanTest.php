<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\DietMeal;
use App\Models\DietMealCompletion;
use App\Models\DietPlan;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Diet plans: staff build a client's weekly plan, the member follows it and builds their own (A11, T8, C10). */
class DietPlanTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday, so "today" is weekday 4.
        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function trainer(): User
    {
        return $this->userWithRole(RoleName::Trainer);
    }

    private function clientOf(User $trainer, array $attributes = []): User
    {
        return $this->customer($attributes + ['trainer_id' => $trainer->id, 'name' => 'Priya Sharma']);
    }

    /** @return array<string, mixed> */
    private function meal(array $overrides = []): array
    {
        return $overrides + [
            'days' => [1, 3],
            'meal_type' => 'breakfast',
            'description' => 'Two egg omelette with brown bread',
            'calories' => 420, 'protein_g' => 30, 'carbs_g' => 40, 'fat_g' => 12,
        ];
    }

    private function planFor(User $client, string $source = DietPlan::TRAINER, array $overrides = []): DietPlan
    {
        return DietPlan::create($overrides + ['customer_id' => $client->id, 'source' => $source, 'created_by' => $client->id, 'name' => 'Lean plan']);
    }

    private function addMeal(DietPlan $plan, int $day, string $type = 'lunch', string $text = 'Dal and rice', ?int $kcal = 500): DietMeal
    {
        return $plan->meals()->create(['day_of_week' => $day, 'meal_type' => $type, 'description' => $text, 'calories' => $kcal]);
    }

    // ---- staff: the plan ---------------------------------------------------------------------------------

    public function test_a_trainer_starts_a_plan_for_their_client(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->put(route('admin.schedules.diet.save', $client), ['name' => 'Cutting plan', 'daily_calories' => 1800, 'notes' => 'No sugar'])
            ->assertRedirect(route('admin.schedules.diet.show', $client))->assertSessionHasNoErrors();

        $plan = DietPlan::firstOrFail();
        $this->assertSame($client->id, $plan->customer_id);
        $this->assertSame(DietPlan::TRAINER, $plan->source);
        $this->assertSame($trainer->id, $plan->created_by);
        $this->assertSame(1800, $plan->daily_calories);

        // Saving again changes the same plan.
        $this->actingAs($trainer)->put(route('admin.schedules.diet.save', $client), ['name' => 'Cutting plan v2', 'daily_calories' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, DietPlan::count());
        $this->assertSame('Cutting plan v2', $plan->fresh()->name);
        $this->assertNull($plan->fresh()->daily_calories);
        $this->assertSame($trainer->id, $plan->fresh()->created_by);
    }

    public function test_the_plan_details_are_checked(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        foreach ([['name' => ''], ['name' => 'x'], ['name' => 'ok name', 'daily_calories' => 100], ['name' => 'ok name', 'daily_calories' => 99999], ['name' => 'ok name', 'notes' => str_repeat('x', 1001)]] as $data) {
            $this->actingAs($trainer)->put(route('admin.schedules.diet.save', $client), $data)->assertSessionHasErrors();
        }

        $this->assertSame(0, DietPlan::count());
    }

    public function test_adding_a_meal_on_several_days_creates_the_plan_if_needed(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->post(route('admin.schedules.diet.meals.store', $client), $this->meal())
            ->assertRedirect(route('admin.schedules.diet.show', $client))->assertSessionHas('success', 'Meal added to 2 days.');

        $plan = DietPlan::firstOrFail();
        $this->assertSame('Diet plan', $plan->name);
        $this->assertSame([1, 3], $plan->meals()->orderBy('day_of_week')->pluck('day_of_week')->all());
        $meal = $plan->meals()->first();
        $this->assertSame('breakfast', $meal->meal_type);
        $this->assertSame(420, $meal->calories);
        $this->assertSame(12, $meal->fat_g);
    }

    public function test_meal_input_is_checked(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $url = route('admin.schedules.diet.meals.store', $client);

        $this->actingAs($trainer)->post($url, $this->meal(['days' => []]))->assertSessionHasErrors('days');
        $this->actingAs($trainer)->post($url, $this->meal(['days' => [9]]))->assertSessionHasErrors('days.0');
        $this->actingAs($trainer)->post($url, $this->meal(['meal_type' => 'midnight_feast']))->assertSessionHasErrors('meal_type');
        $this->actingAs($trainer)->post($url, $this->meal(['description' => '']))->assertSessionHasErrors('description');
        $this->actingAs($trainer)->post($url, $this->meal(['description' => str_repeat('x', 301)]))->assertSessionHasErrors('description');
        $this->actingAs($trainer)->post($url, $this->meal(['calories' => -5]))->assertSessionHasErrors('calories');
        $this->actingAs($trainer)->post($url, $this->meal(['protein_g' => 5000]))->assertSessionHasErrors('protein_g');
        $this->actingAs($trainer)->post($url, $this->meal(['calories' => 'lots']))->assertSessionHasErrors('calories');

        $this->assertSame(0, DietMeal::count());
    }

    public function test_the_calories_and_macros_are_optional(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->post(route('admin.schedules.diet.meals.store', $client), ['days' => [2], 'meal_type' => 'dinner', 'description' => 'Grilled fish and salad'])
            ->assertSessionHasNoErrors();

        $meal = DietMeal::firstOrFail();
        $this->assertNull($meal->calories);
        $this->assertSame('', $meal->nutrition);
    }

    public function test_a_plan_cannot_grow_past_the_limit(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $plan = $this->planFor($client);
        $rows = [];
        for ($i = 0; $i < DietPlan::MAX_MEALS - 1; $i++) {
            $rows[] = ['diet_plan_id' => $plan->id, 'day_of_week' => 1, 'meal_type' => 'lunch', 'description' => 'x', 'created_at' => now(), 'updated_at' => now()];
        }
        DietMeal::insert($rows);

        $this->actingAs($trainer)->post(route('admin.schedules.diet.meals.store', $client), $this->meal(['days' => [1, 2]]))->assertSessionHasErrors('description');
        $this->assertSame(DietPlan::MAX_MEALS - 1, DietMeal::count());
    }

    public function test_a_meal_can_be_changed_and_removed(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $meal = $this->addMeal($this->planFor($client), 2);

        $this->actingAs($trainer)->get(route('admin.schedules.diet.meals.edit', [$client, $meal]))->assertOk()->assertSee('Dal and rice');
        $this->actingAs($trainer)->put(route('admin.schedules.diet.meals.update', [$client, $meal]), [
            'day_of_week' => 5, 'meal_type' => 'dinner', 'description' => 'Paneer and roti', 'calories' => 600,
        ])->assertRedirect(route('admin.schedules.diet.show', $client))->assertSessionHasNoErrors();

        $meal->refresh();
        $this->assertSame(5, $meal->day_of_week);
        $this->assertSame('dinner', $meal->meal_type);
        $this->assertSame('Paneer and roti', $meal->description);

        $this->actingAs($trainer)->put(route('admin.schedules.diet.meals.update', [$client, $meal]), ['day_of_week' => 8, 'meal_type' => 'dinner', 'description' => 'Paneer'])->assertSessionHasErrors('day_of_week');

        $this->actingAs($trainer)->delete(route('admin.schedules.diet.meals.destroy', [$client, $meal]))->assertRedirect();
        $this->assertSame(0, DietMeal::count());
    }

    public function test_removing_the_plan_leaves_the_members_own_plan(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $theirs = $this->planFor($client);
        $this->addMeal($theirs, 1);
        $own = $this->planFor($client, DietPlan::MEMBER, ['name' => 'Mine']);
        $this->addMeal($own, 1, 'dinner', 'My salad');

        $this->actingAs($trainer)->delete(route('admin.schedules.diet.destroy', $client))->assertRedirect();

        $this->assertNull(DietPlan::find($theirs->id));
        $this->assertSame(0, DietMeal::where('diet_plan_id', $theirs->id)->count());
        $this->assertNotNull(DietPlan::find($own->id));
        $this->assertSame(1, DietMeal::where('diet_plan_id', $own->id)->count());
    }

    public function test_the_page_shows_the_plan_by_day_with_totals_and_the_members_own_plan_read_only(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $plan = $this->planFor($client, DietPlan::TRAINER, ['daily_calories' => 1800, 'notes' => 'Drink more water']);
        $this->addMeal($plan, 3, 'lunch', 'Dal and rice', 500);
        $this->addMeal($plan, 3, 'breakfast', 'Poha', 300);
        $own = $this->planFor($client, DietPlan::MEMBER, ['name' => 'Mine']);
        $this->addMeal($own, 1, 'dinner', 'My secret salad', 200);

        $this->actingAs($trainer)->get(route('admin.schedules.diet.show', $client))
            ->assertOk()
            ->assertSeeInOrder(['Poha', 'Dal and rice'])
            ->assertSee('800 kcal')->assertSee('of 1800')
            ->assertSee('Drink more water')
            ->assertSee('The plan Priya Sharma made themselves')
            ->assertSee('My secret salad')
            ->assertSee(route('admin.schedules.diet.meals.edit', [$client, $plan->meals()->first()]), false);
    }

    public function test_staff_cannot_change_the_plan_the_member_made(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $own = $this->planFor($client, DietPlan::MEMBER);
        $meal = $this->addMeal($own, 1);

        $this->actingAs($trainer)->get(route('admin.schedules.diet.meals.edit', [$client, $meal]))->assertNotFound();
        $this->actingAs($trainer)->put(route('admin.schedules.diet.meals.update', [$client, $meal]), ['day_of_week' => 2, 'meal_type' => 'lunch', 'description' => 'Changed by staff'])->assertNotFound();
        $this->actingAs($trainer)->delete(route('admin.schedules.diet.meals.destroy', [$client, $meal]))->assertNotFound();

        $this->assertSame('Dal and rice', $meal->fresh()->description);
    }

    public function test_a_meal_of_another_client_cannot_be_reached_through_this_clients_address(): void
    {
        $trainer = $this->trainer();
        $mine = $this->clientOf($trainer);
        $other = $this->clientOf($trainer, ['name' => 'Other Person']);
        $meal = $this->addMeal($this->planFor($other), 1);

        $this->actingAs($trainer)->delete(route('admin.schedules.diet.meals.destroy', [$mine, $meal]))->assertNotFound();
        $this->assertSame(1, DietMeal::count());
    }

    // ---- who may use the staff pages ---------------------------------------------------------------------------

    public function test_a_trainer_cannot_touch_someone_elses_client(): void
    {
        $mine = $this->trainer();
        $client = $this->clientOf($this->trainer());
        $meal = $this->addMeal($this->planFor($client), 1);

        $this->actingAs($mine)->get(route('admin.schedules.diet.show', $client))->assertNotFound();
        $this->actingAs($mine)->put(route('admin.schedules.diet.save', $client), ['name' => 'Hijack'])->assertNotFound();
        $this->actingAs($mine)->post(route('admin.schedules.diet.meals.store', $client), $this->meal())->assertNotFound();
        $this->actingAs($mine)->get(route('admin.schedules.diet.meals.edit', [$client, $meal]))->assertNotFound();
        $this->actingAs($mine)->delete(route('admin.schedules.diet.destroy', $client))->assertNotFound();

        $this->assertSame(1, DietMeal::count());
    }

    public function test_an_admin_can_work_with_any_client(): void
    {
        $client = $this->clientOf($this->trainer());

        $this->actingAs($this->admin())->post(route('admin.schedules.diet.meals.store', $client), $this->meal())->assertSessionHasNoErrors();

        $this->assertSame(2, DietMeal::count());
    }

    public function test_only_customers_have_a_diet_page(): void
    {
        $this->actingAs($this->admin())->get(route('admin.schedules.diet.show', $this->trainer()))->assertNotFound();
    }

    public function test_a_customer_cannot_use_the_staff_pages_and_guests_go_to_login(): void
    {
        $client = $this->customer();

        $this->actingAs($client)->get(route('admin.schedules.diet.show', $client))->assertForbidden();
        $this->actingAs($client)->post(route('admin.schedules.diet.meals.store', $client), $this->meal())->assertForbidden();
        auth()->logout();
        $this->get(route('admin.schedules.diet.show', $client))->assertRedirect(route('login'));
    }

    public function test_each_staff_permission_is_enforced_separately(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $meal = $this->addMeal($this->planFor($client), 1);

        \Spatie\Permission\Models\Role::findByName('trainer')->revokePermissionTo(['diet_plans.edit', 'diet_plans.delete']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($trainer)->get(route('admin.schedules.diet.show', $client))->assertOk()->assertDontSee('Remove</button>', false);
        $this->actingAs($trainer)->get(route('admin.schedules.diet.meals.edit', [$client, $meal]))->assertForbidden();
        $this->actingAs($trainer)->delete(route('admin.schedules.diet.meals.destroy', [$client, $meal]))->assertForbidden();
        $this->actingAs($trainer)->delete(route('admin.schedules.diet.destroy', $client))->assertForbidden();
        $this->actingAs($trainer)->post(route('admin.schedules.diet.meals.store', $client), $this->meal())->assertSessionHasNoErrors();
    }

    public function test_the_seeder_gives_trainers_admins_and_customers_the_permissions(): void
    {
        foreach ([$this->trainer(), $this->admin()] as $staff) {
            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                $this->assertTrue($staff->can("diet_plans.{$action}"));
            }
        }

        $customer = $this->customer();
        foreach (['view', 'edit', 'complete'] as $action) {
            $this->assertTrue($customer->can("my_diet.{$action}"));
        }
        $this->assertFalse($customer->can('diet_plans.view'));
    }

    public function test_the_schedule_page_links_to_the_diet_plan(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->get(route('admin.schedules.show', $client))->assertOk()->assertSee(route('admin.schedules.diet.show', $client), false);
    }

    public function test_the_diet_tab_on_the_members_page_shows_both_plans(): void
    {
        $client = $this->customer();
        $this->addMeal($this->planFor($client, DietPlan::TRAINER, ['name' => 'Gym plan']), 1, 'lunch', 'Gym lunch');
        $this->addMeal($this->planFor($client, DietPlan::MEMBER, ['name' => 'Own plan']), 2, 'dinner', 'Own dinner');

        $this->actingAs($this->admin())->get(route('admin.users.show', ['user' => $client, 'tab' => 'diet']))
            ->assertOk()->assertSee('Gym plan')->assertSee('Gym lunch')->assertSee('Own plan')->assertSee('Own dinner');
    }

    public function test_a_trainer_only_sees_the_diet_tab_for_their_own_clients(): void
    {
        $trainer = $this->trainer();
        $trainer->givePermissionTo('users.view');
        $mine = $this->clientOf($trainer);
        $notMine = $this->customer();
        $this->addMeal($this->planFor($notMine), 1, 'lunch', 'Hidden lunch');

        $this->actingAs($trainer)->get(route('admin.users.show', $mine))->assertOk()->assertSee('Diet plan');
        $this->actingAs($trainer)->get(route('admin.users.show', ['user' => $notMine, 'tab' => 'diet']))
            ->assertOk()->assertDontSee('Hidden lunch')->assertDontSee('Plan from the gym');
    }

    public function test_changes_to_a_plan_are_logged_without_its_text(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->put(route('admin.schedules.diet.save', $client), ['name' => 'Secret thyroid plan', 'notes' => 'Because of thyroid'])->assertSessionHasNoErrors();

        $log = \App\Models\AuditLog::where('subject_type', (new DietPlan)->getMorphClass())->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('thyroid', json_encode($log->changes).$log->description);
    }

    // ---- the member --------------------------------------------------------------------------------------------

    public function test_a_member_sees_the_plan_from_their_trainer_for_the_chosen_day(): void
    {
        $client = $this->customer();
        $plan = $this->planFor($client, DietPlan::TRAINER, ['daily_calories' => 1800, 'notes' => 'Drink more water']);
        $this->addMeal($plan, 4, 'lunch', 'Thursday lunch');
        $this->addMeal($plan, 1, 'lunch', 'Monday lunch');

        $this->actingAs($client)->get(route('my-diet'))
            ->assertOk()->assertSee('Thursday lunch')->assertDontSee('Monday lunch')->assertSee('Drink more water')->assertSee('Target: 1800 kcal a day');

        $this->actingAs($client)->get(route('my-diet', ['day' => 1]))->assertOk()->assertSee('Monday lunch')->assertDontSee('Thursday lunch');
        $this->actingAs($client)->get(route('my-diet', ['day' => 99]))->assertOk()->assertSee('Thursday lunch');
    }

    public function test_a_member_without_a_plan_sees_a_message(): void
    {
        $this->actingAs($this->customer())->get(route('my-diet'))->assertOk()->assertSee('Your trainer has not given you a diet plan yet');
    }

    public function test_a_member_only_sees_their_own_plans(): void
    {
        $client = $this->customer();
        $other = $this->customer();
        $this->addMeal($this->planFor($other), 4, 'lunch', 'Someone elses lunch');

        $this->actingAs($client)->get(route('my-diet'))->assertOk()->assertDontSee('Someone elses lunch');
    }

    public function test_a_member_builds_their_own_plan(): void
    {
        $client = $this->customer();

        $this->actingAs($client)->post(route('my-diet.meals.store'), $this->meal(['days' => [4], 'description' => 'Oats and milk']))
            ->assertRedirect(route('my-diet', ['day' => 4]))->assertSessionHasNoErrors();

        $plan = DietPlan::firstOrFail();
        $this->assertSame(DietPlan::MEMBER, $plan->source);
        $this->assertSame($client->id, $plan->customer_id);
        $this->assertSame('My own plan', $plan->name);

        $this->actingAs($client)->get(route('my-diet'))->assertOk()->assertSee('Oats and milk');

        $this->actingAs($client)->post(route('my-diet.meals.store'), $this->meal(['days' => []]))->assertSessionHasErrors('days');
        $this->assertSame(1, DietMeal::count());
    }

    public function test_a_member_removes_only_meals_of_their_own_plan(): void
    {
        $client = $this->customer();
        $mine = $this->addMeal($this->planFor($client, DietPlan::MEMBER), 4);
        $trainers = $this->addMeal($this->planFor($client, DietPlan::TRAINER), 4);
        $others = $this->addMeal($this->planFor($this->customer(), DietPlan::MEMBER), 4);

        $this->actingAs($client)->delete(route('my-diet.meals.destroy', $trainers))->assertNotFound();
        $this->actingAs($client)->delete(route('my-diet.meals.destroy', $others))->assertNotFound();
        $this->actingAs($client)->delete(route('my-diet.meals.destroy', $mine))->assertRedirect(route('my-diet', ['day' => 4]));

        $this->assertNull(DietMeal::find($mine->id));
        $this->assertNotNull(DietMeal::find($trainers->id));
        $this->assertNotNull(DietMeal::find($others->id));
    }

    public function test_a_member_ticks_off_todays_meals_in_either_plan_and_can_undo(): void
    {
        $client = $this->customer();
        $a = $this->addMeal($this->planFor($client, DietPlan::TRAINER), 4);
        $b = $this->addMeal($this->planFor($client, DietPlan::MEMBER), 4, 'dinner', 'Own dinner');

        foreach ([$a, $b] as $meal) {
            $this->actingAs($client)->post(route('my-diet.complete', $meal))->assertRedirect(route('my-diet', ['day' => 4]));
            // Ticking twice is harmless.
            $this->actingAs($client)->post(route('my-diet.complete', $meal));
        }

        $this->assertSame(2, DietMealCompletion::count());
        $this->assertEquals(now()->toDateString(), DietMealCompletion::first()->completed_on->toDateString());
        $this->actingAs($client)->get(route('my-diet'))->assertOk()->assertSee('eaten');

        $this->actingAs($client)->delete(route('my-diet.undo', $a))->assertRedirect();
        $this->assertSame(1, DietMealCompletion::count());
    }

    public function test_only_todays_meals_can_be_ticked(): void
    {
        $client = $this->customer();
        $monday = $this->addMeal($this->planFor($client), 1);

        $this->actingAs($client)->post(route('my-diet.complete', $monday))->assertRedirect(route('my-diet', ['day' => 1]))->assertSessionHas('error', "You can only tick off today's meals.");
        $this->assertSame(0, DietMealCompletion::count());
    }

    public function test_a_member_cannot_tick_someone_elses_meal(): void
    {
        $client = $this->customer();
        $others = $this->addMeal($this->planFor($this->customer()), 4);

        $this->actingAs($client)->post(route('my-diet.complete', $others))->assertNotFound();
        $this->actingAs($client)->delete(route('my-diet.undo', $others))->assertNotFound();
        $this->assertSame(0, DietMealCompletion::count());
    }

    public function test_the_member_permissions_are_enforced(): void
    {
        $client = $this->customer();
        $meal = $this->addMeal($this->planFor($client, DietPlan::MEMBER), 4);

        \Spatie\Permission\Models\Role::findByName('customer')->revokePermissionTo(['my_diet.edit', 'my_diet.complete']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($client)->get(route('my-diet'))->assertOk()->assertDontSee('Add a meal to my plan')->assertDontSee('I ate this');
        $this->actingAs($client)->post(route('my-diet.meals.store'), $this->meal())->assertForbidden();
        $this->actingAs($client)->delete(route('my-diet.meals.destroy', $meal))->assertForbidden();
        $this->actingAs($client)->post(route('my-diet.complete', $meal))->assertForbidden();
    }

    public function test_staff_cannot_use_the_member_pages_and_guests_go_to_login(): void
    {
        $this->actingAs($this->trainer())->get(route('my-diet'))->assertForbidden();
        auth()->logout();
        $this->get(route('my-diet'))->assertRedirect(route('login'));
        $this->post(route('my-diet.meals.store'), $this->meal())->assertRedirect(route('login'));
    }

    public function test_the_page_is_closed_to_an_expired_member_and_one_waiting_for_approval(): void
    {
        $expired = $this->customer();
        Membership::create([
            'customer_id' => $expired->id,
            'plan_id' => MembershipPlan::factory()->create(['duration_days' => 30, 'grace_days' => 0])->id,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);

        $this->actingAs($expired)->get(route('my-diet'))->assertRedirect(route('my-membership'));
        $this->actingAs($this->customer(['kyc_status' => 'pending']))->get(route('my-diet'))->assertRedirect(route('kyc.status'));
    }

    public function test_the_member_menu_has_my_diet(): void
    {
        $this->actingAs($this->customer())->get(route('my-fitness'))->assertOk()->assertSee(route('my-diet'), false);
    }

    public function test_deleting_a_meal_removes_its_ticks(): void
    {
        $client = $this->customer();
        $meal = $this->addMeal($this->planFor($client), 4);
        $this->actingAs($client)->post(route('my-diet.complete', $meal));
        $this->assertSame(1, DietMealCompletion::count());

        $meal->delete();

        $this->assertSame(0, DietMealCompletion::count());
    }
}
