<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\WeeklyProgress;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

class ExerciseCompletionTest extends RbacTestCase
{
    private const WEDNESDAY = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();

        // Wednesday 7 Oct 2026, 10:00 in the app timezone.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function item(User $customer, int $day, string $name = null): ScheduledExercise
    {
        return ScheduledExercise::create([
            'customer_id' => $customer->id,
            'exercise_id' => Exercise::factory()->create($name ? ['name' => $name] : [])->id,
            'day_of_week' => $day,
            'sets' => 3,
            'reps' => 10,
        ]);
    }

    public function test_customer_can_tick_off_todays_exercise(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY, 'Goblet Squat');

        $this->actingAs($customer)
            ->post(route('my-schedule.complete', $item))
            ->assertRedirect(route('my-schedule', ['day' => self::WEDNESDAY]));

        $this->assertDatabaseHas('exercise_completions', [
            'customer_id' => $customer->id,
            'scheduled_exercise_id' => $item->id,
            'completed_on' => '2026-10-07',
        ]);

        $this->get(route('my-schedule'))
            ->assertOk()
            ->assertSee('Workout complete', false)
            ->assertSee('1 of 1 exercises done');
    }

    public function test_ticking_twice_does_not_duplicate(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY);

        $this->actingAs($customer);
        $this->post(route('my-schedule.complete', $item));
        $this->post(route('my-schedule.complete', $item))->assertSessionHasNoErrors();

        $this->assertSame(1, ExerciseCompletion::count());
    }

    public function test_customer_can_undo_a_tick(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY);

        $this->actingAs($customer);
        $this->post(route('my-schedule.complete', $item));
        $this->delete(route('my-schedule.undo', $item))->assertRedirect();

        $this->assertSame(0, ExerciseCompletion::count());
    }

    public function test_only_todays_exercises_can_be_ticked(): void
    {
        $customer = $this->customer();
        $monday = $this->item($customer, 1);
        $friday = $this->item($customer, 5);

        $this->actingAs($customer);

        $this->post(route('my-schedule.complete', $monday))->assertSessionHas('error');
        $this->post(route('my-schedule.complete', $friday))->assertSessionHas('error');
        $this->assertSame(0, ExerciseCompletion::count());
    }

    public function test_customer_cannot_tick_or_undo_another_customers_exercise(): void
    {
        $owner = $this->customer();
        $item = $this->item($owner, self::WEDNESDAY);
        ExerciseCompletion::create(['customer_id' => $owner->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-10-07']);

        $this->actingAs($this->customer());

        $this->post(route('my-schedule.complete', $item))->assertNotFound();
        $this->delete(route('my-schedule.undo', $item))->assertNotFound();
        $this->assertSame(1, ExerciseCompletion::count());
    }

    public function test_ticking_requires_the_complete_permission(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY);
        Role::findByName('customer')->revokePermissionTo('my_schedule.complete');

        $this->actingAs($customer)->post(route('my-schedule.complete', $item))->assertForbidden();

        // They can still view; the page just has no buttons.
        $this->get(route('my-schedule'))->assertOk()->assertDontSee('Mark done');
        $this->assertSame(0, ExerciseCompletion::count());
    }

    public function test_trainers_cannot_tick_for_customers(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY);

        $this->actingAs($this->userWithRole(RoleName::Trainer))
            ->post(route('my-schedule.complete', $item))
            ->assertForbidden();
    }

    public function test_page_shows_progress_missed_and_done_states(): void
    {
        $customer = $this->customer();
        $this->item($customer, 1, 'Monday Missed Press');
        $today1 = $this->item($customer, self::WEDNESDAY, 'Wed Done Row');
        $this->item($customer, self::WEDNESDAY, 'Wed Todo Curl');
        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $today1->id, 'completed_on' => '2026-10-07']);

        $this->actingAs($customer);

        $this->get(route('my-schedule'))
            ->assertSee('1 of 2 done')
            ->assertSee('Mark done')
            ->assertDontSee('Workout complete', false);

        // A past day with nothing ticked reads "Missed" and has no button.
        $this->get(route('my-schedule', ['day' => 1]))
            ->assertSee('Monday Missed Press')
            ->assertSee('Missed')
            ->assertDontSee('Mark done');

        // This week: 1 of 3 done.
        $this->get(route('my-schedule'))->assertSee('1 of 3 exercises done');
    }

    public function test_only_the_current_week_counts_toward_progress(): void
    {
        $customer = $this->customer();
        $item = $this->item($customer, self::WEDNESDAY);

        // Done last Wednesday, not this one.
        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-09-30']);

        $progress = new WeeklyProgress($customer);
        $this->assertFalse($progress->isDone($item));
        $this->assertSame(0, $progress->summary(collect([self::WEDNESDAY => collect([$item])]))['done']);

        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-10-07']);

        $progress = new WeeklyProgress($customer);
        $this->assertTrue($progress->isDone($item));
        $this->assertSame(100, $progress->summary(collect([self::WEDNESDAY => collect([$item])]))['percent']);
    }

    public function test_week_boundaries_are_monday_to_sunday(): void
    {
        $progress = new WeeklyProgress($this->customer());

        $this->assertSame('2026-10-05', $progress->start->toDateString()); // Monday
        $this->assertSame('2026-10-11', $progress->end->toDateString());   // Sunday
    }

    public function test_trainer_sees_customer_progress(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $customer = $this->customer(['trainer_id' => $trainer->id]);
        $done = $this->item($customer, self::WEDNESDAY, 'Finished Lunge');
        $this->item($customer, 4, 'Pending Fly');
        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $done->id, 'completed_on' => '2026-10-07']);

        $this->actingAs($trainer);

        $this->get(route('admin.schedules.show', $customer))
            ->assertOk()
            ->assertSee('1 of 2 done · 50%', false)
            ->assertSee('Finished Lunge')
            ->assertSee('&#10003; Done', false);

        $this->get(route('admin.schedules.index'))->assertOk()->assertSee('1/2');
    }

    public function test_removing_an_exercise_from_the_plan_removes_its_ticks(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $customer = $this->customer(['trainer_id' => $trainer->id]);
        $item = $this->item($customer, self::WEDNESDAY);
        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-10-07']);

        $this->actingAs($trainer)
            ->delete(route('admin.schedules.items.destroy', [$customer, $item]))
            ->assertRedirect();

        $this->assertSame(0, ExerciseCompletion::count());
    }

    public function test_dashboard_shows_todays_progress(): void
    {
        $customer = $this->customer();
        $a = $this->item($customer, self::WEDNESDAY);
        $this->item($customer, self::WEDNESDAY);
        ExerciseCompletion::create(['customer_id' => $customer->id, 'scheduled_exercise_id' => $a->id, 'completed_on' => '2026-10-07']);

        $this->actingAs($customer)->get(route('dashboard'))->assertOk()->assertSee('1/2 done');
    }
}
