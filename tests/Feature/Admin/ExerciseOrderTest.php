<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\ScheduledExercise;
use App\Models\User;
use Illuminate\Support\Carbon;

class ExerciseOrderTest extends RbacTestCase
{
    private const MONDAY = 1;

    private User $trainer;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->giveCustomersTheSchedule();
        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $this->customer = $this->customer(['trainer_id' => $this->trainer->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Add an exercise to the customer's day via the real endpoint, so it lands at the end. */
    private function assign(string $name, array $days = [self::MONDAY], array $extra = []): void
    {
        $exercise = Exercise::firstOrCreate(['name' => $name], ['muscle_group' => 'chest', 'is_active' => true]);

        $this->actingAs($this->trainer)->post(route('admin.schedules.items.store', $this->customer), $extra + [
            'exercise_id' => $exercise->id, 'days' => $days, 'sets' => 3, 'reps' => 10,
        ])->assertSessionHasNoErrors();
    }

    /** @return array<int, string> exercise names of a day, in the order the customer will see them */
    private function order(int $day = self::MONDAY): array
    {
        return ScheduledExercise::with('exercise')
            ->where('customer_id', $this->customer->id)->where('day_of_week', $day)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->pluck('exercise.name')->all();
    }

    private function positions(int $day = self::MONDAY): array
    {
        return ScheduledExercise::where('customer_id', $this->customer->id)->where('day_of_week', $day)
            ->orderBy('sort_order')->orderBy('id')->pluck('sort_order')->all();
    }

    private function item(string $name, int $day = self::MONDAY): ScheduledExercise
    {
        return ScheduledExercise::where('customer_id', $this->customer->id)->where('day_of_week', $day)
            ->whereHas('exercise', fn ($q) => $q->where('name', $name))->firstOrFail();
    }

    private function move(string $name, string $direction, int $day = self::MONDAY)
    {
        return $this->actingAs($this->trainer)->post(
            route('admin.schedules.items.move', [$this->customer, $this->item($name, $day)]),
            ['direction' => $direction],
        );
    }

    public function test_exercises_are_added_in_the_order_the_trainer_assigns_them(): void
    {
        $this->assign('Squat');
        $this->assign('Bench Press');
        $this->assign('Row');

        $this->assertSame(['Squat', 'Bench Press', 'Row'], $this->order());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_each_day_has_its_own_order_starting_at_one(): void
    {
        $this->assign('Squat', [1, 3]);
        $this->assign('Row', [3]);
        $this->assign('Curl', [1]);

        $this->assertSame(['Squat', 'Curl'], $this->order(1));
        $this->assertSame(['Squat', 'Row'], $this->order(3));
        $this->assertSame([1, 2], $this->positions(3));
    }

    public function test_trainer_can_move_an_exercise_up_and_down(): void
    {
        $this->assign('A');
        $this->assign('B');
        $this->assign('C');

        $this->move('C', 'up')->assertRedirect();
        $this->assertSame(['A', 'C', 'B'], $this->order());

        $this->move('A', 'down');
        $this->assertSame(['C', 'A', 'B'], $this->order());

        $this->move('B', 'up');
        $this->assertSame(['C', 'B', 'A'], $this->order());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_moving_past_the_ends_does_nothing(): void
    {
        $this->assign('A');
        $this->assign('B');

        $this->move('A', 'up')->assertRedirect();
        $this->move('B', 'down')->assertRedirect();

        $this->assertSame(['A', 'B'], $this->order());
    }

    public function test_move_only_affects_the_chosen_day(): void
    {
        $this->assign('A', [1, 2]);
        $this->assign('B', [1, 2]);

        $this->move('B', 'up', 1);

        $this->assertSame(['B', 'A'], $this->order(1));
        $this->assertSame(['A', 'B'], $this->order(2));
    }

    public function test_legacy_ties_are_resolved_stably(): void
    {
        // Two rows share a position (as old data could); moving still produces a clean 1..n.
        $a = ScheduledExercise::create(['customer_id' => $this->customer->id, 'exercise_id' => Exercise::factory()->create(['name' => 'A'])->id, 'day_of_week' => 1, 'sort_order' => 0, 'sets' => 3, 'reps' => 5]);
        ScheduledExercise::create(['customer_id' => $this->customer->id, 'exercise_id' => Exercise::factory()->create(['name' => 'B'])->id, 'day_of_week' => 1, 'sort_order' => 0, 'sets' => 3, 'reps' => 5]);

        $this->move('A', 'down');

        $this->assertSame(['B', 'A'], $this->order());
        $this->assertSame([1, 2], $this->positions());
        $this->assertNotNull($a->fresh());
    }

    public function test_removing_an_exercise_closes_the_gap(): void
    {
        $this->assign('A');
        $this->assign('B');
        $this->assign('C');

        $this->actingAs($this->trainer)->delete(route('admin.schedules.items.destroy', [$this->customer, $this->item('A')]))->assertRedirect();

        $this->assertSame(['B', 'C'], $this->order());
        $this->assertSame([1, 2], $this->positions());
    }

    public function test_edit_can_place_an_exercise_at_a_specific_position(): void
    {
        $this->assign('A');
        $this->assign('B');
        $this->assign('C');
        $c = $this->item('C');

        $this->actingAs($this->trainer)->put(route('admin.schedules.items.update', [$this->customer, $c]), [
            'exercise_id' => $c->exercise_id, 'day_of_week' => 1, 'sets' => 3, 'reps' => 10, 'position' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['C', 'A', 'B'], $this->order());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_position_too_high_means_last(): void
    {
        $this->assign('A');
        $this->assign('B');
        $a = $this->item('A');

        $this->actingAs($this->trainer)->put(route('admin.schedules.items.update', [$this->customer, $a]), [
            'exercise_id' => $a->exercise_id, 'day_of_week' => 1, 'sets' => 3, 'reps' => 10, 'position' => 50,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['B', 'A'], $this->order());
    }

    public function test_moving_to_another_day_inserts_there_and_closes_the_gap_behind(): void
    {
        $this->assign('A', [1]);
        $this->assign('B', [1]);
        $this->assign('C', [1]);
        $this->assign('X', [2]);
        $this->assign('Y', [2]);
        $a = $this->item('A', 1);

        // A moves from Monday to Tuesday, as the second exercise.
        $this->actingAs($this->trainer)->put(route('admin.schedules.items.update', [$this->customer, $a]), [
            'exercise_id' => $a->exercise_id, 'day_of_week' => 2, 'sets' => 3, 'reps' => 10, 'position' => 2,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['B', 'C'], $this->order(1));
        $this->assertSame([1, 2], $this->positions(1));
        $this->assertSame(['X', 'A', 'Y'], $this->order(2));
        $this->assertSame([1, 2, 3], $this->positions(2));
    }

    public function test_editing_details_without_a_position_keeps_the_order(): void
    {
        $this->assign('A');
        $this->assign('B');
        $a = $this->item('A');

        $this->actingAs($this->trainer)->put(route('admin.schedules.items.update', [$this->customer, $a]), [
            'exercise_id' => $a->exercise_id, 'day_of_week' => 1, 'sets' => 8, 'reps' => 10,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['A', 'B'], $this->order());
        $this->assertSame(8, $a->fresh()->sets);
    }

    public function test_invalid_position_and_direction_are_rejected(): void
    {
        $this->assign('A');
        $a = $this->item('A');

        $this->actingAs($this->trainer);

        $this->put(route('admin.schedules.items.update', [$this->customer, $a]), [
            'exercise_id' => $a->exercise_id, 'day_of_week' => 1, 'sets' => 3, 'reps' => 10, 'position' => 0,
        ])->assertSessionHasErrors('position');

        $this->post(route('admin.schedules.items.move', [$this->customer, $a]), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');
    }

    public function test_reordering_requires_the_edit_permission_and_the_right_customer(): void
    {
        $this->assign('A');
        $this->assign('B');
        $b = $this->item('B');

        // Customers (and anyone without schedules.edit) cannot reorder.
        $this->actingAs($this->customer)->post(route('admin.schedules.items.move', [$this->customer, $b]), ['direction' => 'up'])->assertForbidden();
        $this->assertSame(['A', 'B'], $this->order());

        // An item cannot be reordered through another customer's URL.
        $this->actingAs($this->trainer)
            ->post(route('admin.schedules.items.move', [$this->customer(), $b]), ['direction' => 'up'])
            ->assertNotFound();
        $this->assertSame(['A', 'B'], $this->order());
    }

    public function test_customer_sees_exercises_in_the_trainers_order_with_step_numbers(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00', config('app.timezone'))); // Monday

        $this->assign('Warm-up Jog');
        $this->assign('Heavy Squat');
        $this->assign('Cool-down Stretch');
        $this->move('Cool-down Stretch', 'up'); // Warm-up, Squat→ now: Warm-up, Cool-down, Squat
        $this->move('Heavy Squat', 'up');       // Warm-up, Squat, Cool-down

        $this->actingAs($this->customer)
            ->get(route('my-schedule'))
            ->assertOk()
            ->assertSeeInOrder(['Exercise 1 of 3', 'Warm-up Jog', 'Exercise 2 of 3', 'Heavy Squat', 'Exercise 3 of 3', 'Cool-down Stretch'])
            ->assertSee('Do these in order');
    }

    public function test_up_next_follows_the_order_as_exercises_are_ticked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00', config('app.timezone'))); // Monday

        $this->assign('First Move');
        $this->assign('Second Move');

        $this->actingAs($this->customer);

        // Nothing done yet: the badge sits on exercise 1, before exercise 2 starts.
        $first = $this->get(route('my-schedule'));
        $first->assertSeeInOrder(['Exercise 1 of 2', 'Up next', 'First Move', 'Exercise 2 of 2', 'Second Move']);
        $this->assertSame(1, substr_count($first->getContent(), 'Up next'));

        $this->post(route('my-schedule.complete', $this->item('First Move')));

        // First is done, so the badge moves to exercise 2.
        $second = $this->get(route('my-schedule'));
        $second->assertSeeInOrder(['Exercise 1 of 2', 'First Move', 'Exercise 2 of 2', 'Up next', 'Second Move']);
        $this->assertSame(1, substr_count($second->getContent(), 'Up next'));

        // Everything done: no "Up next" any more.
        $this->post(route('my-schedule.complete', $this->item('Second Move')));
        $this->get(route('my-schedule'))->assertDontSee('Up next')->assertSee('Workout complete', false);
    }

    public function test_up_next_is_only_shown_on_todays_page(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00', config('app.timezone'))); // Monday

        $this->assign('Friday Press', [5]);

        $this->actingAs($this->customer)->get(route('my-schedule', ['day' => 5]))->assertOk()->assertSee('Friday Press')->assertDontSee('Up next');
    }

    public function test_trainer_board_shows_positions_and_reorder_buttons(): void
    {
        $this->assign('A');
        $this->assign('B');

        $this->actingAs($this->trainer)
            ->get(route('admin.schedules.show', $this->customer))
            ->assertOk()
            ->assertSee('Move B earlier')
            ->assertSee('Exercise 2 of 2')
            ->assertSee('id="day-1"', false);
    }
}
