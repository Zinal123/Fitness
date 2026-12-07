<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Pausing a membership: the end date moves back, check-in is blocked meanwhile, and ending a pause early gives days back.
 */
class MembershipFreezeTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A 30-day membership: by default 1 Oct to 30 Oct, so it is running today. */
    private function membership(?User $customer = null, string $start = '2026-10-01', int $days = 30): Membership
    {
        $customer ??= $this->customer();
        $plan = MembershipPlan::factory()->create(['duration_days' => $days]);
        $s = Carbon::parse($start);

        return Membership::create([
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => $s,
            'ends_on' => $s->copy()->addDays($days - 1), 'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
    }

    private function freeze(Membership $membership, string $from, int $days, string $reason = 'Travel')
    {
        return $this->post(route('admin.memberships.freeze.store', $membership), ['starts_on' => $from, 'days' => $days, 'reason' => $reason]);
    }

    // ---- access -----------------------------------------------------------

    public function test_only_staff_with_the_freeze_permission_can_freeze(): void
    {
        $membership = $this->membership();
        $this->get(route('admin.memberships.freeze.create', $membership))->assertRedirect(route('login'));

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.memberships.freeze.create', $membership))->assertForbidden();
            $this->freeze($membership, '2026-10-10', 7)->assertForbidden();
        }

        $this->assertSame(0, MembershipFreeze::count());

        $this->actingAs($this->admin())->get(route('admin.memberships.freeze.create', $membership))->assertOk()->assertSee('Freeze membership');
    }

    // ---- freezing ---------------------------------------------------------

    public function test_a_freeze_moves_the_end_date_back_by_the_frozen_days(): void
    {
        $membership = $this->membership(); // ends 30 Oct

        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-10', 7)->assertRedirect()->assertSessionHas('success');

        $freeze = MembershipFreeze::firstOrFail();
        $this->assertSame('2026-10-10', $freeze->starts_on->toDateString());
        $this->assertSame('2026-10-16', $freeze->ends_on->toDateString());
        $this->assertSame(7, $freeze->days);
        $this->assertSame('Travel', $freeze->reason);
        $this->assertSame('2026-11-06', $membership->fresh()->ends_on->toDateString());
    }

    public function test_status_is_frozen_only_while_the_freeze_covers_today(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-07', 5); // 7 to 11 Oct

        $this->assertSame('frozen', $membership->fresh()->status);
        $this->assertSame(0, Membership::active()->count());
        $this->assertSame(1, Membership::frozen()->count());

        Carbon::setTestNow(Carbon::parse('2026-10-12 10:00', config('app.timezone')));
        $this->assertSame('active', $membership->fresh()->status);
        $this->assertSame(1, Membership::active()->count());
        $this->assertSame(0, Membership::frozen()->count());
    }

    public function test_a_future_freeze_leaves_the_membership_active_until_it_starts(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-20', 5);

        $this->assertSame('active', $membership->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-10-21 10:00', config('app.timezone')));
        $this->assertSame('frozen', $membership->fresh()->status);
    }

    public function test_a_frozen_member_cannot_be_checked_in_and_the_reason_says_why(): void
    {
        $customer = $this->customer();
        $membership = $this->membership($customer);
        $staff = $this->admin();
        $this->actingAs($staff);
        $this->freeze($membership, '2026-10-07', 5);

        $this->post(route('admin.attendance.check-in'), ['customer_id' => $customer->id])
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'frozen until 11 Oct 2026'));

        $this->assertSame(0, \App\Models\Attendance::count());

        Carbon::setTestNow(Carbon::parse('2026-10-12 10:00', config('app.timezone')));
        $this->post(route('admin.attendance.check-in'), ['customer_id' => $customer->id]);
        $this->assertSame(1, \App\Models\Attendance::count());
    }

    public function test_the_customer_sees_that_their_membership_is_paused(): void
    {
        $customer = $this->customer();
        $this->membership($customer);
        $this->actingAs($this->admin());
        $this->freeze(Membership::firstOrFail(), '2026-10-07', 5);

        $this->actingAs($customer)->get(route('my-membership'))
            ->assertOk()->assertSee('Frozen')->assertSee('paused until 11 Oct 2026');
    }

    public function test_the_membership_list_shows_frozen_ones_and_filters_them(): void
    {
        $paused = $this->membership($this->customer(['name' => 'Paused Pat']));
        $this->membership($this->customer(['name' => 'Running Ron']));
        $this->actingAs($this->admin());
        $this->freeze($paused, '2026-10-07', 5);

        $this->get(route('admin.memberships.index', ['status' => 'frozen']))
            ->assertOk()->assertSee('Paused Pat')->assertDontSee('Running Ron');
        $this->get(route('admin.memberships.index', ['status' => 'active']))
            ->assertSee('Running Ron')->assertDontSee('Paused Pat');
    }

    // ---- rules ------------------------------------------------------------

    public function test_the_length_of_a_freeze_is_limited(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());

        $this->freeze($membership, '2026-10-10', 1)->assertSessionHasErrors('days');   // below the minimum of 3
        $this->freeze($membership, '2026-10-10', 31)->assertSessionHasErrors('days');  // above 30 at a time

        $this->assertSame(0, MembershipFreeze::count());
        $this->assertSame('2026-10-30', $membership->fresh()->ends_on->toDateString());
    }

    public function test_a_membership_has_a_total_freeze_allowance(): void
    {
        $membership = $this->membership(null, '2026-10-01', 90); // ends 29 Dec
        $this->actingAs($this->admin());

        $this->freeze($membership, '2026-10-10', 20)->assertSessionHasNoErrors();
        $this->freeze($membership, '2026-11-10', 11)->assertSessionHasErrors('days'); // 20 + 11 > 30
        $this->freeze($membership, '2026-11-10', 10)->assertSessionHasNoErrors();      // 20 + 10 = 30

        $this->assertSame(2, MembershipFreeze::count());
        $this->assertSame('2026-12-29', $membership->fresh()->ends_on->copy()->subDays(30)->toDateString());
    }

    public function test_a_freeze_cannot_start_in_the_past_or_outside_the_membership(): void
    {
        $membership = $this->membership(); // 1 to 30 Oct
        $this->actingAs($this->admin());

        $this->freeze($membership, '2026-10-05', 5)->assertSessionHasErrors('days');
        $this->freeze($membership, '2026-11-02', 5)->assertSessionHasErrors('days');

        $this->assertSame(0, MembershipFreeze::count());
    }

    public function test_freezes_cannot_overlap(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-10', 7)->assertSessionHasNoErrors();

        $this->freeze($membership, '2026-10-14', 5)->assertSessionHasErrors('days');

        $this->assertSame(1, MembershipFreeze::count());
    }

    public function test_cancelled_and_ended_memberships_cannot_be_frozen(): void
    {
        $cancelled = $this->membership();
        $cancelled->update(['cancelled_at' => now()]);
        $ended = $this->membership(null, '2026-08-01');
        $this->actingAs($this->admin());

        $this->freeze($cancelled, '2026-10-10', 5)->assertSessionHasErrors('days');
        $this->freeze($ended, '2026-10-10', 5)->assertSessionHasErrors('days');

        $this->assertSame(0, MembershipFreeze::count());
    }

    public function test_a_freeze_that_would_run_into_the_next_membership_is_refused(): void
    {
        $customer = $this->customer();
        $current = $this->membership($customer);                       // 1 to 30 Oct
        $this->membership($customer, '2026-10-31');                    // renewal already booked from 31 Oct
        $this->actingAs($this->admin());

        $this->freeze($current, '2026-10-10', 5)->assertSessionHasErrors('days');

        $this->assertSame('2026-10-30', $current->fresh()->ends_on->toDateString());
        $this->assertSame(0, MembershipFreeze::count());
    }

    // ---- ending a freeze early -------------------------------------------

    public function test_ending_a_running_freeze_gives_the_unused_days_back(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        // Freeze from today for 10 days (7 to 16 Oct), then let it run to the 9th and end it on the 10th.
        $this->freeze($membership, '2026-10-07', 10)->assertSessionHasNoErrors();
        $this->assertSame('2026-11-09', $membership->fresh()->ends_on->toDateString());

        Carbon::setTestNow(Carbon::parse('2026-10-10 09:00', config('app.timezone')));
        $freeze = MembershipFreeze::firstOrFail();
        $this->delete(route('admin.memberships.freeze.destroy', [$membership, $freeze]))->assertRedirect()->assertSessionHas('success');

        // Frozen 7, 8, 9 Oct = 3 days kept; 7 days given back.
        $this->assertSame(3, $freeze->fresh()->days);
        $this->assertSame('2026-10-09', $freeze->fresh()->ends_on->toDateString());
        $this->assertSame('2026-11-02', $membership->fresh()->ends_on->toDateString());
        $this->assertSame('active', $membership->fresh()->status);
    }

    public function test_cancelling_a_freeze_that_has_not_started_restores_the_end_date(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-20', 7);
        $freeze = MembershipFreeze::firstOrFail();
        $this->assertSame('2026-11-06', $membership->fresh()->ends_on->toDateString());

        $this->delete(route('admin.memberships.freeze.destroy', [$membership, $freeze]))->assertRedirect();

        $this->assertSame(0, MembershipFreeze::count());
        $this->assertSame('2026-10-30', $membership->fresh()->ends_on->toDateString());
    }

    public function test_a_finished_freeze_cannot_be_undone(): void
    {
        $membership = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($membership, '2026-10-08', 3); // 8 to 10 Oct
        $freeze = MembershipFreeze::firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-10-15 10:00', config('app.timezone')));
        $this->delete(route('admin.memberships.freeze.destroy', [$membership, $freeze]))->assertSessionHasErrors('freeze');

        $this->assertSame('2026-11-02', $membership->fresh()->ends_on->toDateString());
    }

    public function test_a_freeze_belonging_to_another_membership_cannot_be_released_through_this_one(): void
    {
        $a = $this->membership();
        $b = $this->membership();
        $this->actingAs($this->admin());
        $this->freeze($b, '2026-10-20', 5);
        $freezeOfB = MembershipFreeze::firstOrFail();

        $this->delete(route('admin.memberships.freeze.destroy', [$a, $freezeOfB]))->assertNotFound();

        $this->assertSame(1, MembershipFreeze::count());
    }

    public function test_freezing_is_written_to_the_audit_log(): void
    {
        $membership = $this->membership();
        $this->actingAs($admin = $this->admin());
        $this->freeze($membership, '2026-10-10', 7);

        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.frozen', 'subject_id' => $membership->id, 'user_id' => $admin->id]);
    }
}
