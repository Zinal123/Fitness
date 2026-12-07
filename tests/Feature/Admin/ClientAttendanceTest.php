<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceStats;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

/** Trainers see how often their clients come to the gym (T6). */
class ClientAttendanceTest extends RbacTestCase
{
    private User $trainer;

    private User $mine;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 18 Nov 2026.
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00', config('app.timezone')));

        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $this->mine = $this->customer(['name' => 'Mina Mine', 'trainer_id' => $this->trainer->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function visit(User $customer, string $at, ?string $out = null): Attendance
    {
        return Attendance::create(['customer_id' => $customer->id, 'checked_in_at' => $at, 'checked_out_at' => $out]);
    }

    public function test_a_trainer_sees_streak_counts_and_visits_of_their_client(): void
    {
        $this->visit($this->mine, '2026-11-18 07:00:00', '2026-11-18 08:15:00');
        $this->visit($this->mine, '2026-11-17 18:00:00');
        $this->visit($this->mine, '2026-11-16 18:00:00');
        $this->visit($this->mine, '2026-10-02 18:00:00');

        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $this->mine))
            ->assertOk()
            ->assertSee('Mina Mine')
            ->assertSee('Day streak')->assertSee('days in a row')
            ->assertSee('Visits per week')
            ->assertSee('Wed, 18 Nov 2026')->assertSee('07:00')->assertSee('1h 15m')
            ->assertSee('Fri, 02 Oct 2026')
            ->assertDontSee('has not visited for');
    }

    public function test_the_numbers_are_the_clients_own(): void
    {
        foreach (['2026-11-18', '2026-11-17', '2026-11-16'] as $day) {
            $this->visit($this->mine, "$day 18:00:00");
        }

        $stats = app(AttendanceStats::class)->forCustomer($this->mine);

        $this->assertSame(3, $stats['streak']);
        $this->assertSame(3, $stats['this_week']);
        $this->assertSame(3, $stats['this_month']);
        $this->assertSame(3, $stats['total']);
    }

    public function test_a_client_who_stopped_coming_is_flagged(): void
    {
        $this->visit($this->mine, '2026-11-05 18:00:00');   // 13 days ago

        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $this->mine))
            ->assertOk()->assertSee('has not visited for')->assertSee('13 days');
    }

    public function test_a_client_with_no_visits_says_so(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $this->mine))
            ->assertOk()->assertSee('has not been checked in at the front desk yet')->assertSee('No visits recorded yet')->assertSee('No visits in the last 12 weeks');
    }

    public function test_visits_are_counted_per_week_for_twelve_weeks(): void
    {
        $this->visit($this->mine, '2026-11-18 07:00:00');   // this week (Mon 16 Nov)
        $this->visit($this->mine, '2026-11-16 07:00:00');   // this week
        $this->visit($this->mine, '2026-11-10 07:00:00');   // week of 9 Nov
        $this->visit($this->mine, '2026-08-31 07:00:00');   // week of 31 Aug = first of the 12 weeks
        $this->visit($this->mine, '2026-08-30 07:00:00');   // a week too early: not shown

        $weeks = app(AttendanceStats::class)->weeklyVisits($this->mine);

        $this->assertCount(12, $weeks);
        $this->assertSame('Week of 31 Aug 2026', $weeks[0]['label']);
        $this->assertSame(1, $weeks[0]['value']);
        $this->assertSame(1, $weeks[10]['value']);
        $this->assertSame('2 visits', $weeks[11]['text']);
        $this->assertSame(4, collect($weeks)->sum('value'));
    }

    public function test_a_trainer_cannot_see_someone_elses_client_or_a_non_customer(): void
    {
        $other = $this->customer(['trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
        $unassigned = $this->customer();

        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $other))->assertNotFound();
        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $unassigned))->assertNotFound();
        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $this->admin()))->assertNotFound();
    }

    public function test_admins_see_any_customer_and_customers_nobody(): void
    {
        $this->actingAs($this->admin())->get(route('admin.schedules.attendance', $this->mine))->assertOk();
        $this->actingAs($this->customer())->get(route('admin.schedules.attendance', $this->mine))->assertForbidden();
    }

    public function test_it_needs_the_attendance_permission(): void
    {
        Role::findByName('trainer')->revokePermissionTo('attendance.view');

        $this->actingAs($this->trainer)->get(route('admin.schedules.attendance', $this->mine))->assertForbidden();
    }

    public function test_the_schedule_page_links_to_the_visits(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))
            ->assertOk()->assertSee(route('admin.schedules.attendance', $this->mine), false)->assertSee('View visits');

        Role::findByName('trainer')->revokePermissionTo('attendance.view');
        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))
            ->assertOk()->assertDontSee('View visits');
    }

    public function test_the_client_list_shows_when_each_client_last_came(): void
    {
        $recent = $this->customer(['name' => 'Ravi Recent', 'trainer_id' => $this->trainer->id]);
        $quiet = $this->customer(['name' => 'Quiet Quinn', 'trainer_id' => $this->trainer->id]);
        $this->visit($recent, '2026-11-17 18:00:00');
        $this->visit($quiet, '2026-11-02 18:00:00');
        // Mina Mine never came.

        $page = $this->actingAs($this->trainer)->get(route('admin.schedules.index'))
            ->assertOk()->assertSee('Last visit')->assertSee('Yesterday')->assertSee('16 days ago')->assertSee('Never');

        $page->assertSee(route('admin.schedules.attendance', $quiet), false);
    }

    public function test_the_client_list_hides_the_column_without_the_attendance_permission(): void
    {
        Role::findByName('trainer')->revokePermissionTo('attendance.view');

        $this->actingAs($this->trainer)->get(route('admin.schedules.index'))
            ->assertOk()->assertSee('Mina Mine')->assertDontSee('Last visit');
    }
}
