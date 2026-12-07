<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\BodyMeasurement;
use App\Models\Exercise;
use App\Models\ScheduledExercise;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** The tabs on a customer's page in the admin panel (A4): workout plan, diet plan, penalties, biometric logs. */
class UserDetailTabsTest extends RbacTestCase
{
    private function tab(User $actor, User $user, ?string $tab)
    {
        return $this->actingAs($actor)->get(route('admin.users.show', ['user' => $user, 'tab' => $tab]));
    }

    public function test_a_customer_page_offers_all_four_tabs_to_an_admin(): void
    {
        $this->tab($this->admin(), $this->customer(), null)
            ->assertOk()
            ->assertSee('Workout plan')->assertSee('Diet plan')->assertSee('Penalties')->assertSee('Biometric logs')
            ->assertSee('Effective permissions');
    }

    public function test_a_staff_page_has_no_tabs(): void
    {
        $this->tab($this->admin(), $this->admin(), null)
            ->assertOk()->assertDontSee('Biometric logs')->assertDontSee('tab=penalties', false);
    }

    public function test_the_workout_tab_lists_the_plan_by_day(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create(['name' => 'Goblet Squat']);
        ScheduledExercise::create(['customer_id' => $customer->id, 'trainer_id' => $this->admin()->id, 'exercise_id' => $exercise->id, 'day_of_week' => 3, 'sort_order' => 1, 'sets' => 3, 'reps' => 12]);

        $this->tab($this->admin(), $customer, 'workout')
            ->assertOk()->assertSee('Wednesday')->assertSee('Goblet Squat')->assertSee('3 sets × 12 reps')
            ->assertDontSee('Effective permissions');
    }

    public function test_an_empty_workout_plan_says_so(): void
    {
        $this->tab($this->admin(), $this->customer(['name' => 'Newbie Nair']), 'workout')
            ->assertOk()->assertSee('Newbie Nair has no workout plan yet');
    }

    public function test_the_diet_tab_shows_the_plans_and_the_penalty_tab_shows_the_history(): void
    {
        $this->tab($this->admin(), $this->customer(['name' => 'Dietless Dev']), 'diet')->assertOk()->assertSee('No diet plan from the gym yet')->assertSee('Dietless Dev has not made their own plan');
        $this->tab($this->admin(), $this->customer(['name' => 'Spotless Sam']), 'penalties')->assertOk()->assertSee('Issue a penalty')->assertSee('No penalties on Spotless Sam');
    }

    public function test_the_biometric_tab_shows_measurements_and_visits(): void
    {
        $customer = $this->customer();
        BodyMeasurement::create(['customer_id' => $customer->id, 'measured_on' => '2026-11-01', 'weight_kg' => 72.5]);
        Attendance::create(['customer_id' => $customer->id, 'checked_in_at' => '2026-11-02 07:00:00', 'checked_out_at' => '2026-11-02 08:25:00']);

        $this->tab($this->admin(), $customer, 'biometrics')
            ->assertOk()->assertSee('72.5 kg')->assertSee('01 Nov 2026')->assertSee('1h 25m');
    }

    public function test_the_biometric_tab_only_shows_what_the_viewer_may_see(): void
    {
        Role::findByName('admin')->revokePermissionTo('attendance.view');
        $customer = $this->customer();

        $this->tab($this->admin(), $customer, 'biometrics')
            ->assertOk()->assertSee('Weight and measurements')->assertDontSee('Gym visits');
    }

    public function test_a_tab_the_viewer_may_not_open_falls_back_to_the_overview(): void
    {
        Role::findByName('admin')->revokePermissionTo(['schedules.view']);

        $this->tab($this->admin(), $this->customer(), 'workout')
            ->assertOk()->assertSee('Effective permissions')->assertDontSee('repeats every week');
    }

    public function test_an_unknown_tab_falls_back_to_the_overview(): void
    {
        $this->tab($this->admin(), $this->customer(), 'nonsense')->assertOk()->assertSee('Effective permissions');
    }

    public function test_someone_without_the_users_permission_still_cannot_open_the_page(): void
    {
        $this->tab($this->customer(), $this->customer(), 'workout')->assertForbidden();
    }
}
