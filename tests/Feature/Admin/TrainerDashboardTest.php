<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\GymClass;
use App\Models\ScheduledExercise;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

/** The trainer's own dashboard (T3): my clients, who to follow up, who trains today, my classes. */
class TrainerDashboardTest extends RbacTestCase
{
    private User $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 18 Nov 2026.
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00', config('app.timezone')));

        $this->trainer = $this->userWithRole(RoleName::Trainer);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function client(string $name, array $attributes = []): User
    {
        return $this->customer(array_merge(['name' => $name, 'trainer_id' => $this->trainer->id, 'created_at' => '2026-09-01'], $attributes));
    }

    private function plan(User $client, int $day, int $count = 1): array
    {
        $items = [];

        foreach (range(1, $count) as $i) {
            $items[] = ScheduledExercise::create([
                'customer_id' => $client->id, 'trainer_id' => $this->trainer->id, 'exercise_id' => Exercise::factory()->create()->id,
                'day_of_week' => $day, 'sort_order' => $i, 'sets' => 3, 'reps' => 10,
            ]);
        }

        return $items;
    }

    private function visit(User $client, string $at, ?string $out = null): void
    {
        Attendance::create(['customer_id' => $client->id, 'checked_in_at' => $at, 'checked_out_at' => $out]);
    }

    private function dashboard()
    {
        return $this->actingAs($this->trainer)->get(route('dashboard'))->assertOk();
    }

    // ---- the summary -------------------------------------------------------------------------

    public function test_a_trainer_sees_only_their_own_clients_in_the_numbers(): void
    {
        $withPlan = $this->client('Planned Priya');
        $this->client('Waiting Wasim');
        $this->plan($withPlan, 1);
        $this->customer(['name' => 'Someone Elses', 'trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
        $this->client('Gone Away', ['is_active' => false]);

        $page = $this->dashboard()->assertSee('Here is how your clients are doing today')->assertSee('My clients')->assertSee('Waiting for a workout plan');

        $this->assertSame(2, $this->panel('clients', $page));
        $this->assertSame(1, $this->panel('withoutPlan', $page));
    }

    private function panel(string $key, $response): mixed
    {
        return $response->viewData('trainerPanel')[$key];
    }

    public function test_a_trainer_with_no_clients_is_told_how_to_get_some(): void
    {
        $this->dashboard()->assertSee('No clients are assigned to you yet');
    }

    // ---- training today ----------------------------------------------------------------------

    public function test_clients_with_a_workout_today_are_listed_with_progress_and_presence(): void
    {
        $inside = $this->client('Inside Ishaan');
        $done = $this->client('Done Divya');
        $rest = $this->client('Rest Day Rahul');
        $items = $this->plan($inside, 3, 4);                                   // Wednesday
        $this->plan($done, 3, 2);
        $this->plan($rest, 5);                                                 // Friday: not today

        $this->visit($rest, '2026-11-17 18:00:00');                            // active, so not in the follow-up list either
        $this->visit($inside, '2026-11-18 08:00:00');                          // still inside
        $this->visit($done, '2026-11-18 06:00:00', '2026-11-18 07:00:00');     // came and left
        ExerciseCompletion::create(['customer_id' => $inside->id, 'scheduled_exercise_id' => $items[0]->id, 'completed_on' => '2026-11-18']);
        ExerciseCompletion::create(['customer_id' => $inside->id, 'scheduled_exercise_id' => $items[1]->id, 'completed_on' => '2026-11-18']);
        foreach ($done->scheduledExercises as $item) {
            ExerciseCompletion::create(['customer_id' => $done->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-11-18']);
        }

        $this->dashboard()
            ->assertSee('Clients training today')
            ->assertSee('Inside Ishaan')->assertSee('2/4 done')->assertSee('In the gym now')
            ->assertSee('Done Divya')->assertSee('2/2 done')->assertSee('Visited today')
            ->assertDontSee('Rest Day Rahul');
    }

    public function test_yesterdays_ticks_do_not_count_as_done_today(): void
    {
        $client = $this->client('Yesterday Yash');
        $items = $this->plan($client, 3, 2);
        ExerciseCompletion::create(['customer_id' => $client->id, 'scheduled_exercise_id' => $items[0]->id, 'completed_on' => '2026-11-17']);

        $this->dashboard()->assertSee('0/2 done');
    }

    public function test_nobody_training_today_says_so(): void
    {
        $this->plan($this->client('Friday Fatima'), 5);

        $this->dashboard()->assertSee('None of your clients has a workout planned for today');
    }

    // ---- who to follow up --------------------------------------------------------------------

    public function test_clients_who_stopped_coming_are_listed_longest_gap_first(): void
    {
        $regular = $this->client('Regular Rani');
        $this->visit($regular, '2026-11-17 18:00:00');
        $this->visit($this->client('Slow Sunil'), '2026-11-10 18:00:00');      // 8 days
        $this->visit($this->client('Lapsed Lata'), '2026-10-20 18:00:00');     // 29 days
        $this->client('Never Nikhil');                                         // member since September, never came
        $this->client('Brand New Bina', ['created_at' => '2026-11-16']);       // joined 2 days ago: not lapsed

        $page = $this->dashboard()->assertSee('Worth a message')
            ->assertSee('Never visited')->assertSee('29 days ago')->assertSee('8 days ago')
            ->assertDontSee('Regular Rani')->assertDontSee('Brand New Bina');

        $this->assertSame(3, $this->panel('quietTotal', $page));
        $this->assertSame(['Never Nikhil', 'Lapsed Lata', 'Slow Sunil'], $this->panel('quiet', $page)->map(fn ($row) => $row['customer']->name)->all());
    }

    public function test_exactly_seven_days_counts_but_six_does_not(): void
    {
        $this->visit($this->client('Seven Sana'), '2026-11-11 18:00:00');
        $this->visit($this->client('Six Samir'), '2026-11-12 18:00:00');

        $this->dashboard()->assertSee('Seven Sana')->assertDontSee('Six Samir');
    }

    public function test_the_list_is_capped_but_the_total_is_not(): void
    {
        foreach (range(1, 10) as $i) {
            $this->client("Quiet Client $i");
        }

        $page = $this->dashboard()->assertSee('and 2 more');

        $this->assertSame(10, $this->panel('quietTotal', $page));
        $this->assertCount(8, $this->panel('quiet', $page));
    }

    public function test_the_follow_up_block_needs_the_attendance_permission(): void
    {
        $this->client('Never Nikhil');
        Role::findByName('trainer')->revokePermissionTo('attendance.view');

        $this->dashboard()->assertSee('My clients')->assertDontSee('Worth a message')->assertDontSee('Not seen for');
    }

    // ---- my classes --------------------------------------------------------------------------

    public function test_a_trainer_sees_their_own_classes_for_the_coming_week_with_bookings(): void
    {
        $mine = GymClass::factory()->create(['name' => 'Morning Yoga', 'trainer_id' => $this->trainer->id, 'capacity' => 10]);
        $theirs = GymClass::factory()->create(['name' => 'Spin Class', 'trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);

        $soon = ClassSession::factory()->create(['gym_class_id' => $mine->id, 'starts_at' => '2026-11-19 07:00', 'ends_at' => '2026-11-19 08:00']);
        ClassSession::factory()->create(['gym_class_id' => $mine->id, 'starts_at' => '2026-11-30 07:00', 'ends_at' => '2026-11-30 08:00']);       // too far ahead
        ClassSession::factory()->create(['gym_class_id' => $mine->id, 'starts_at' => '2026-11-17 07:00', 'ends_at' => '2026-11-17 08:00']);       // already over
        ClassSession::factory()->create(['gym_class_id' => $mine->id, 'starts_at' => '2026-11-20 07:00', 'ends_at' => '2026-11-20 08:00', 'cancelled_at' => now()]);
        ClassSession::factory()->create(['gym_class_id' => $theirs->id, 'starts_at' => '2026-11-19 09:00', 'ends_at' => '2026-11-19 10:00']);

        foreach (range(1, 3) as $i) {
            ClassBooking::create(['class_session_id' => $soon->id, 'customer_id' => $this->customer()->id, 'status' => ClassBooking::BOOKED, 'queued_at' => now()]);
        }

        $page = $this->dashboard()
            ->assertSee('My classes')->assertSee('Morning Yoga')->assertSee('Thu, 19 Nov')->assertSee('07:00–08:00')->assertSee('3/10 booked')
            ->assertSee(route('admin.sessions.show', $soon), false)
            ->assertDontSee('Spin Class');

        $this->assertCount(1, $this->panel('classes', $page));
    }

    public function test_no_classes_this_week_says_so(): void
    {
        $this->dashboard()->assertSee('You have no classes in the next 7 days');
    }

    // ---- who gets this -----------------------------------------------------------------------

    public function test_admins_and_customers_do_not_get_the_trainer_blocks(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertDontSee('Waiting for a workout plan')->assertDontSee('Worth a message');
        $this->actingAs($this->customer())->get(route('dashboard'))->assertOk()->assertDontSee('Waiting for a workout plan');
    }

    public function test_a_trainer_without_the_schedules_permission_gets_the_plain_dashboard(): void
    {
        Role::findByName('trainer')->revokePermissionTo('schedules.view');

        $this->dashboard()->assertDontSee('Waiting for a workout plan')->assertDontSee('My clients');
    }
}
