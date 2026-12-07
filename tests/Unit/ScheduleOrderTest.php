<?php

namespace Tests\Unit;

use App\Models\Exercise;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\ScheduleOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ordering service in isolation: positions must always end up as 1, 2, 3 ... per customer per day.
 */
class ScheduleOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private ScheduleOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->create();
        $this->order = new ScheduleOrder();
    }

    private function add(string $name, int $day = 1, ?int $position = null): ScheduledExercise
    {
        return ScheduledExercise::create([
            'customer_id' => $this->customer->id,
            'exercise_id' => Exercise::factory()->create(['name' => $name])->id,
            'day_of_week' => $day,
            'sort_order' => $position ?? $this->order->nextPosition($this->customer->id, $day),
            'sets' => 3,
            'reps' => 10,
        ]);
    }

    /** @return array<int, string> */
    private function names(int $day = 1): array
    {
        return ScheduledExercise::with('exercise')->where('customer_id', $this->customer->id)->where('day_of_week', $day)
            ->orderBy('sort_order')->orderBy('id')->get()->pluck('exercise.name')->all();
    }

    private function positions(int $day = 1): array
    {
        return ScheduledExercise::where('customer_id', $this->customer->id)->where('day_of_week', $day)
            ->orderBy('sort_order')->orderBy('id')->pluck('sort_order')->all();
    }

    public function test_next_position_starts_at_one_and_counts_per_day(): void
    {
        $this->assertSame(1, $this->order->nextPosition($this->customer->id, 1));

        $this->add('A', 1);
        $this->add('B', 1);
        $this->add('C', 2);

        $this->assertSame(3, $this->order->nextPosition($this->customer->id, 1));
        $this->assertSame(2, $this->order->nextPosition($this->customer->id, 2));
        $this->assertSame(1, $this->order->nextPosition($this->customer->id, 3));
    }

    public function test_next_position_is_per_customer(): void
    {
        $this->add('A');
        $other = User::factory()->create();

        $this->assertSame(1, $this->order->nextPosition($other->id, 1));
    }

    public function test_compact_closes_gaps_and_breaks_ties_stably(): void
    {
        $this->add('A', 1, 5);
        $this->add('B', 1, 5);   // tie with A: created later, so after it
        $this->add('C', 1, 12);

        $this->order->compact($this->customer->id, 1);

        $this->assertSame(['A', 'B', 'C'], $this->names());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_move_swaps_neighbours_only(): void
    {
        $a = $this->add('A');
        $b = $this->add('B');
        $c = $this->add('C');

        $this->order->move($b, 'down');
        $this->assertSame(['A', 'C', 'B'], $this->names());

        $this->order->move($b, 'up');
        $this->order->move($b, 'up');
        $this->assertSame(['B', 'A', 'C'], $this->names());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_move_at_the_edges_is_a_no_op(): void
    {
        $a = $this->add('A');
        $b = $this->add('B');

        $this->order->move($a, 'up');
        $this->order->move($b, 'down');

        $this->assertSame(['A', 'B'], $this->names());
        $this->assertSame([1, 2], $this->positions());
    }

    public function test_move_normalises_a_messy_day_first(): void
    {
        $this->add('A', 1, 10);
        $b = $this->add('B', 1, 20);

        $this->order->move($b, 'up');

        $this->assertSame(['B', 'A'], $this->names());
        $this->assertSame([1, 2], $this->positions());
    }

    public function test_place_inserts_at_the_requested_position(): void
    {
        $this->add('A');
        $this->add('B');
        $c = $this->add('C');

        $this->order->place($c, 1, 2);

        $this->assertSame(['A', 'C', 'B'], $this->names());
        $this->assertSame([1, 2, 3], $this->positions());
    }

    public function test_place_clamps_the_position_into_range(): void
    {
        $a = $this->add('A');
        $this->add('B');
        $c = $this->add('C');

        $this->order->place($c, 1, 0);    // too low -> first
        $this->assertSame(['C', 'A', 'B'], $this->names());

        $this->order->place($a, 1, 99);   // too high -> last
        $this->assertSame(['C', 'B', 'A'], $this->names());

        $this->order->place($c, 1, null); // null -> last
        $this->assertSame(['B', 'A', 'C'], $this->names());
    }

    public function test_place_on_another_day_moves_it_and_closes_the_old_gap(): void
    {
        $a = $this->add('A', 1);
        $this->add('B', 1);
        $this->add('X', 2);

        $this->order->place($a, 2, 1);

        $this->assertSame(['B'], $this->names(1));
        $this->assertSame([1], $this->positions(1));
        $this->assertSame(['A', 'X'], $this->names(2));
        $this->assertSame([1, 2], $this->positions(2));
        $this->assertSame(2, $a->day_of_week, 'model reflects the new day');
    }

    public function test_ordering_never_touches_another_customer(): void
    {
        $this->add('Mine');
        $other = User::factory()->create();
        $theirs = ScheduledExercise::create([
            'customer_id' => $other->id, 'exercise_id' => Exercise::factory()->create()->id,
            'day_of_week' => 1, 'sort_order' => 7, 'sets' => 3, 'reps' => 10,
        ]);

        $this->order->compact($this->customer->id, 1);

        $this->assertSame(7, $theirs->fresh()->sort_order);
    }
}
