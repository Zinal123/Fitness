<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\ScheduledExercise;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ExerciseScheduleTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();
    }

    private ?User $theTrainer = null;

    /** One trainer per test; every customer made with customer() is assigned to them (trainers only reach their own clients). */
    private function trainer(): User
    {
        return $this->theTrainer ??= $this->userWithRole(RoleName::Trainer);
    }

    protected function customer(array $attributes = []): User
    {
        return parent::customer($attributes + ['trainer_id' => $this->trainer()->id]);
    }

    private function schedule(User $customer, Exercise $exercise, int $day, array $overrides = []): ScheduledExercise
    {
        return ScheduledExercise::create($overrides + [
            'customer_id' => $customer->id,
            'exercise_id' => $exercise->id,
            'day_of_week' => $day,
            'sets' => 3,
            'reps' => 10,
        ]);
    }

    private function assignPayload(Exercise $exercise, array $overrides = []): array
    {
        return $overrides + [
            'exercise_id' => $exercise->id,
            'days' => [1, 3, 5],
            'sets' => 4,
            'reps' => 12,
            'rest_seconds' => 60,
            'notes' => 'Slow tempo',
        ];
    }

    // ---- access control -------------------------------------------------

    public function test_guests_and_customers_cannot_use_trainer_tools(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();

        $this->get(route('admin.schedules.index'))->assertRedirect(route('login'));

        $this->actingAs($customer);
        $this->get(route('admin.exercises.index'))->assertForbidden();
        $this->get(route('admin.schedules.index'))->assertForbidden();
        $this->get(route('admin.schedules.show', $customer))->assertForbidden();
        $this->post(route('admin.schedules.items.store', $customer), $this->assignPayload($exercise))->assertForbidden();
        $this->assertDatabaseCount('scheduled_exercises', 0);
    }

    public function test_trainer_has_training_tools_but_no_user_admin_access(): void
    {
        $this->actingAs($this->trainer());

        $this->get(route('admin.exercises.index'))->assertOk();
        $this->get(route('admin.schedules.index'))->assertOk();
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('my-schedule'))->assertForbidden();
    }

    public function test_trainer_can_create_and_edit_exercises_but_not_delete(): void
    {
        $this->actingAs($this->trainer());

        $this->post(route('admin.exercises.store'), [
            'name' => 'Cable Fly', 'muscle_group' => 'chest', 'equipment' => 'Cable', 'is_active' => 1,
        ])->assertRedirect(route('admin.exercises.index'));

        $exercise = Exercise::where('name', 'Cable Fly')->firstOrFail();

        $this->put(route('admin.exercises.update', $exercise), [
            'name' => 'Cable Fly', 'muscle_group' => 'chest', 'is_active' => 0,
        ])->assertRedirect();
        $this->assertFalse($exercise->fresh()->is_active);

        $this->delete(route('admin.exercises.destroy', $exercise))->assertForbidden();
    }

    public function test_exercise_validation(): void
    {
        Exercise::factory()->create(['name' => 'Squat']);

        $this->actingAs($this->trainer())
            ->post(route('admin.exercises.store'), [
                'name' => 'Squat', 'muscle_group' => 'wings', 'video_url' => 'javascript:alert(1)', 'is_active' => 1,
            ])
            ->assertSessionHasErrors(['name', 'muscle_group', 'video_url']);
    }

    public function test_exercise_in_use_cannot_be_deleted_but_unused_can(): void
    {
        $admin = $this->admin();
        $used = Exercise::factory()->create();
        $unused = Exercise::factory()->create();
        $this->schedule($this->customer(), $used, 1);

        $this->actingAs($admin);

        $this->delete(route('admin.exercises.destroy', $used))->assertSessionHas('error');
        $this->assertDatabaseHas('exercises', ['id' => $used->id]);

        $this->delete(route('admin.exercises.destroy', $unused))->assertRedirect(route('admin.exercises.index'));
        $this->assertDatabaseMissing('exercises', ['id' => $unused->id]);
    }

    // ---- assigning ------------------------------------------------------

    public function test_trainer_assigns_one_exercise_to_several_days(): void
    {
        $trainer = $this->trainer();
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();

        $this->actingAs($trainer)
            ->post(route('admin.schedules.items.store', $customer), $this->assignPayload($exercise))
            ->assertRedirect(route('admin.schedules.show', $customer))
            ->assertSessionHas('success');

        $rows = ScheduledExercise::where('customer_id', $customer->id)->orderBy('day_of_week')->get();

        $this->assertSame([1, 3, 5], $rows->pluck('day_of_week')->all());
        $this->assertTrue($rows->every(fn ($r) => $r->trainer_id === $trainer->id && $r->sets === 4 && $r->reps === 12));
    }

    public function test_assigning_twice_skips_days_already_scheduled(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();
        $this->schedule($customer, $exercise, 3);

        $this->actingAs($this->trainer())
            ->post(route('admin.schedules.items.store', $customer), $this->assignPayload($exercise, ['days' => [3, 4]]))
            ->assertSessionHas('success');

        $this->assertSame(2, $customer->scheduledExercises()->count());
    }

    public function test_assignment_validation(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();
        $inactive = Exercise::factory()->inactive()->create();

        $this->actingAs($this->trainer());
        $url = route('admin.schedules.items.store', $customer);

        $this->post($url, $this->assignPayload($exercise, ['days' => []]))->assertSessionHasErrors('days');
        $this->post($url, $this->assignPayload($exercise, ['days' => [0, 8]]))->assertSessionHasErrors(['days.0', 'days.1']);
        $this->post($url, $this->assignPayload($exercise, ['reps' => null, 'duration_minutes' => null]))->assertSessionHasErrors(['reps', 'duration_minutes']);
        $this->post($url, $this->assignPayload($exercise, ['sets' => 0]))->assertSessionHasErrors('sets');
        $this->post($url, $this->assignPayload($inactive))->assertSessionHasErrors('exercise_id');
        $this->post($url, $this->assignPayload($exercise, ['exercise_id' => 9999]))->assertSessionHasErrors('exercise_id');

        // Duration alone is a valid prescription (e.g. cardio).
        $this->post($url, $this->assignPayload($exercise, ['reps' => null, 'duration_minutes' => 30, 'days' => [2]]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('scheduled_exercises', 1);
    }

    public function test_schedules_can_only_be_built_for_customers(): void
    {
        $exercise = Exercise::factory()->create();
        $staff = $this->admin();

        $this->actingAs($this->trainer());

        $this->get(route('admin.schedules.show', $staff))->assertNotFound();
        $this->post(route('admin.schedules.items.store', $staff), $this->assignPayload($exercise))->assertNotFound();
        $this->assertDatabaseCount('scheduled_exercises', 0);
    }

    // ---- editing --------------------------------------------------------

    public function test_trainer_can_edit_move_and_remove_an_item(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();
        $item = $this->schedule($customer, $exercise, 1);

        $this->actingAs($this->trainer());

        $this->put(route('admin.schedules.items.update', [$customer, $item]), [
            'exercise_id' => $exercise->id, 'day_of_week' => 4, 'sets' => 5, 'reps' => 5,
        ])->assertRedirect(route('admin.schedules.show', $customer).'#day-4'); // back to the day it now lives on

        $item->refresh();
        $this->assertSame(4, $item->day_of_week);
        $this->assertSame(5, $item->sets);

        $this->delete(route('admin.schedules.items.destroy', [$customer, $item]))->assertRedirect();
        $this->assertModelMissing($item);
    }

    public function test_moving_an_item_onto_a_day_with_the_same_exercise_is_rejected(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();
        $item = $this->schedule($customer, $exercise, 1);
        $this->schedule($customer, $exercise, 2);

        $this->actingAs($this->trainer())
            ->put(route('admin.schedules.items.update', [$customer, $item]), [
                'exercise_id' => $exercise->id, 'day_of_week' => 2, 'sets' => 3, 'reps' => 10,
            ])
            ->assertSessionHasErrors('day_of_week');
    }

    public function test_item_can_keep_its_exercise_after_the_exercise_is_deactivated(): void
    {
        $customer = $this->customer();
        $exercise = Exercise::factory()->create();
        $item = $this->schedule($customer, $exercise, 1);
        $exercise->update(['is_active' => false]);

        $this->actingAs($this->trainer())
            ->put(route('admin.schedules.items.update', [$customer, $item]), [
                'exercise_id' => $exercise->id, 'day_of_week' => 1, 'sets' => 6, 'reps' => 10,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(6, $item->fresh()->sets);
    }

    public function test_an_item_cannot_be_reached_through_another_customers_url(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $item = $this->schedule($owner, Exercise::factory()->create(), 1);

        $this->actingAs($this->trainer());

        $this->get(route('admin.schedules.items.edit', [$other, $item]))->assertNotFound();
        $this->delete(route('admin.schedules.items.destroy', [$other, $item]))->assertNotFound();
        $this->assertModelExists($item);
    }

    public function test_permissions_are_enforced_per_action(): void
    {
        $customer = $this->customer();
        $item = $this->schedule($customer, Exercise::factory()->create(), 1);

        // A "viewer" role: can open every customer's schedule but not change them.
        $role = Role::create(['name' => 'schedule-viewer']);
        $role->givePermissionTo(['schedules.view', 'schedules.all']);
        $viewer = User::factory()->create();
        $viewer->assignRole($role);

        $this->actingAs($viewer);
        $this->get(route('admin.schedules.show', $customer))->assertOk()->assertDontSee('Assign an exercise');
        $this->get(route('admin.schedules.items.edit', [$customer, $item]))->assertForbidden();
        $this->delete(route('admin.schedules.items.destroy', [$customer, $item]))->assertForbidden();
    }

    public function test_board_shows_the_week_grouped_by_day(): void
    {
        $customer = $this->customer();
        $this->schedule($customer, Exercise::factory()->create(['name' => 'Zottman Curl']), 2);

        $this->actingAs($this->trainer())
            ->get(route('admin.schedules.show', $customer))
            ->assertOk()
            ->assertSee('Zottman Curl')
            ->assertSee('Rest day');
    }

    // ---- customer portal ------------------------------------------------

    public function test_customer_sees_the_exercises_for_each_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone'))); // Wednesday

        $customer = $this->customer();
        $this->schedule($customer, Exercise::factory()->create(['name' => 'Monday Press']), 1);
        $this->schedule($customer, Exercise::factory()->create(['name' => 'Wednesday Row']), 3, ['notes' => 'Squeeze at the top']);

        $this->actingAs($customer);

        // Default view = today (Wednesday).
        $this->get(route('my-schedule'))
            ->assertOk()
            ->assertSee('Wednesday Row')
            ->assertSee('Squeeze at the top')
            // The picker for adding my own lists the whole library, so look at the schedule cards (their headings).
            ->assertDontSee('>Monday Press</h3>', false);

        $this->get(route('my-schedule', ['day' => 1]))
            ->assertSee('>Monday Press</h3>', false)
            ->assertDontSee('>Wednesday Row</h3>', false);

        // A day with nothing scheduled is a rest day; junk input falls back to today.
        $this->get(route('my-schedule', ['day' => 7]))->assertSee('Rest day');
        $this->get(route('my-schedule', ['day' => 99]))->assertSee('Wednesday Row');
        $this->get(route('my-schedule', ['day' => 'abc']))->assertSee('Wednesday Row');

        Carbon::setTestNow();
    }

    public function test_customer_never_sees_another_customers_schedule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));

        $me = $this->customer();
        $other = $this->customer();
        $this->schedule($other, Exercise::factory()->create(['name' => 'Secret Deadlift']), 3);

        $response = $this->actingAs($me)
            ->get(route('my-schedule'))
            ->assertOk()
            // The name is in the library everyone may pick from; it must not be on my week.
            ->assertDontSee('>Secret Deadlift</h3>', false)
            ->assertSee('No workouts assigned yet');
        $this->assertTrue($response->viewData('byDay')->isEmpty());

        Carbon::setTestNow();
    }

    public function test_dashboard_shows_todays_workout_to_customers_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));

        $customer = $this->customer();
        $this->schedule($customer, Exercise::factory()->create(['name' => 'Goblet Squat']), 3);

        $this->actingAs($customer)->get(route('dashboard'))->assertSee("Today's workout", false)->assertSee('Goblet Squat');
        $this->actingAs($this->trainer())->get(route('dashboard'))->assertDontSee("Today's workout", false);

        Carbon::setTestNow();
    }

    public function test_schedule_follows_the_configured_timezone_not_utc(): void
    {
        // 23:30 UTC on Tuesday is already Wednesday 05:00 in Asia/Kolkata.
        config(['app.timezone' => 'Asia/Kolkata']);
        date_default_timezone_set('Asia/Kolkata');
        Carbon::setTestNow(Carbon::parse('2026-10-06 23:30', 'UTC'));

        $this->assertSame(3, ScheduledExercise::today());

        Carbon::setTestNow();
        date_default_timezone_set('UTC');
    }

    public function test_customer_without_the_permission_cannot_open_the_portal_page(): void
    {
        Role::findByName('customer')->revokePermissionTo('my_schedule.view');

        $this->actingAs($this->customer())->get(route('my-schedule'))->assertForbidden();
    }

    // ---- seeding / upgrade path ----------------------------------------

    public function test_reseeding_grants_only_new_permissions_and_keeps_customisations(): void
    {
        // Customisation made in the UI: admins may not delete exercises.
        Role::findByName('admin')->revokePermissionTo('exercises.delete');

        // Pretend "schedules.create" is a brand-new module permission.
        Permission::findByName('schedules.create')->delete();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('trainer')->hasPermissionTo('schedules.create'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('schedules.create'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('schedules.create'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('exercises.delete'));
    }
}
