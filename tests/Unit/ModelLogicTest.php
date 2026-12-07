<?php

namespace Tests\Unit;

use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\ScheduledExercise;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pure model logic: no database, so these are fast and isolate calculation bugs.
 */
class ModelLogicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone'))); // Wednesday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function membership(string $start, string $end, ?string $cancelled = null): Membership
    {
        return new Membership(['starts_on' => $start, 'ends_on' => $end, 'cancelled_at' => $cancelled]);
    }

    // ---- Membership -------------------------------------------------------

    public function test_membership_status_boundaries(): void
    {
        $this->assertSame('upcoming', $this->membership('2026-10-08', '2026-11-06')->status);   // starts tomorrow
        $this->assertSame('active', $this->membership('2026-10-07', '2026-11-05')->status);     // first day is today
        $this->assertSame('active', $this->membership('2026-09-08', '2026-10-07')->status);     // last day is today
        $this->assertSame('expired', $this->membership('2026-09-07', '2026-10-06')->status);    // ended yesterday
        $this->assertSame('cancelled', $this->membership('2026-09-01', '2026-12-01', '2026-10-01')->status); // cancelled wins
    }

    public function test_days_left_and_progress(): void
    {
        $lastDay = $this->membership('2026-09-08', '2026-10-07');   // 30 days, today is the last
        $this->assertSame(1, $lastDay->days_left);
        $this->assertSame(100, $lastDay->progress_percent);

        $firstDay = $this->membership('2026-10-07', '2026-11-05');  // 30 days, today is the first
        $this->assertSame(30, $firstDay->days_left);
        $this->assertSame(3, $firstDay->progress_percent);

        $future = $this->membership('2026-10-20', '2026-11-18');
        $this->assertSame(0, $future->days_left, 'not running yet');
        $this->assertSame(0, $future->progress_percent);

        $this->assertSame(0, $this->membership('2026-08-01', '2026-08-30')->days_left, 'expired');
    }

    public function test_membership_dates_are_stored_as_plain_dates(): void
    {
        $m = $this->membership('2026-10-07', '2026-11-05');

        $this->assertSame('2026-10-07', $m->getAttributes()['starts_on']);
        $this->assertSame('2026-11-05', $m->getAttributes()['ends_on']);

        $m->starts_on = Carbon::parse('2026-12-01 18:30');
        $this->assertSame('2026-12-01', $m->getAttributes()['starts_on'], 'time of day is dropped');
    }

    public function test_overlap_query_treats_end_dates_as_inclusive(): void
    {
        $sql = Membership::overlapping(1, '2026-10-01', '2026-10-31', 9)->toSql();

        $this->assertStringContainsString('"starts_on" <=', $sql);
        $this->assertStringContainsString('"ends_on" >=', $sql);
        $this->assertStringContainsString('"id" !=', $sql);
    }

    // ---- MembershipPlan ---------------------------------------------------

    public function test_plan_duration_labels(): void
    {
        $label = fn (int $days) => (new MembershipPlan(['duration_days' => $days]))->duration_label;

        $this->assertSame('1 month', $label(30));
        $this->assertSame('3 months', $label(90));
        $this->assertSame('6 months', $label(180));
        $this->assertSame('1 year', $label(365));
        $this->assertSame('45 days', $label(45));
        $this->assertSame('1 day', $label(1));
    }

    public function test_plan_feature_list_ignores_blank_lines_and_whitespace(): void
    {
        $plan = new MembershipPlan(['features' => "  Gym access \r\n\r\n Lockers\n   \nTowels  "]);

        $this->assertSame(['Gym access', 'Lockers', 'Towels'], $plan->feature_list);
        $this->assertSame([], (new MembershipPlan(['features' => null]))->feature_list);
    }

    public function test_plan_price_is_formatted_with_the_currency(): void
    {
        config(['gym.currency' => '₹']);

        $this->assertSame('₹4,000', (new MembershipPlan(['price' => 4000]))->formatted_price);
    }

    // ---- ScheduledExercise ------------------------------------------------

    public function test_prescription_wording(): void
    {
        $p = fn (array $a) => (new ScheduledExercise($a))->prescription;

        $this->assertSame('3 sets × 12 reps', $p(['sets' => 3, 'reps' => 12]));
        $this->assertSame('1 set × 30 min', $p(['sets' => 1, 'duration_minutes' => 30]));
        $this->assertSame('2 sets × 10 reps × 5 min', $p(['sets' => 2, 'reps' => 10, 'duration_minutes' => 5]));
    }

    public function test_weekday_dates_within_the_current_monday_to_sunday_week(): void
    {
        $this->assertSame(7, ScheduledExercise::today() + 4); // Wednesday = 3
        $this->assertSame('2026-10-05', ScheduledExercise::dateInWeek(1)->toDateString());
        $this->assertSame('2026-10-07', ScheduledExercise::dateInWeek(3)->toDateString());
        $this->assertSame('2026-10-11', ScheduledExercise::dateInWeek(7)->toDateString());

        // A Sunday still belongs to the week that started on the previous Monday.
        $sunday = Carbon::parse('2026-10-11 23:30', config('app.timezone'));
        $this->assertSame('2026-10-05', ScheduledExercise::dateInWeek(1, $sunday)->toDateString());
    }

    public function test_every_weekday_has_a_name(): void
    {
        $this->assertCount(7, ScheduledExercise::DAYS);
        $this->assertSame('Monday', ScheduledExercise::DAYS[1]);
        $this->assertSame('Sunday', ScheduledExercise::DAYS[7]);
    }

    // ---- Exercise ---------------------------------------------------------

    public function test_exercise_labels_and_tags(): void
    {
        $e = new Exercise(['muscle_group' => 'full_body', 'goals' => ['strength'], 'avoid_for' => ['knee']]);

        $this->assertSame('Full body', $e->muscle_group_label);
        $this->assertSame(['strength'], $e->goals);
        $this->assertSame('Custom', (new Exercise(['muscle_group' => 'custom']))->muscle_group_label);
    }

    // ---- FitnessProfile ---------------------------------------------------

    public function test_profile_labels_and_completeness(): void
    {
        $p = new FitnessProfile(['goal' => 'fat_loss', 'experience' => 'beginner', 'limitations' => ['knee', 'wrist']]);

        $this->assertSame('Lose fat', $p->goal_label);
        $this->assertStringStartsWith('Beginner', $p->experience_label);
        $this->assertSame(['Knee problem', 'Wrist problem'], $p->limitation_labels);
        $this->assertTrue($p->isComplete());

        $this->assertFalse((new FitnessProfile(['goal' => 'fat_loss']))->isComplete());
        $this->assertNull((new FitnessProfile())->goal_label);
    }

    public function test_bmi_needs_both_measurements(): void
    {
        $this->assertSame(22.9, (new FitnessProfile(['height_cm' => 175, 'weight_kg' => 70]))->bmi);
        $this->assertNull((new FitnessProfile(['weight_kg' => 70]))->bmi);
        $this->assertNull((new FitnessProfile())->bmi);
    }

    public function test_cycle_dates_before_the_recorded_period_have_no_phase(): void
    {
        $p = new FitnessProfile([
            'tracks_cycle' => true, 'cycle_length_days' => 28, 'period_length_days' => 5,
            'last_period_start' => '2026-10-01',
        ]);

        $this->assertSame(7, $p->cycleDayOn(now()));
        $this->assertNull($p->cycleDayOn(Carbon::parse('2026-09-30')));
        $this->assertSame(1, $p->cycleDayOn(Carbon::parse('2026-10-29'))); // next cycle begins
    }
}
