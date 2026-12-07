<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Exceptions\CheckInException;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MembershipExpiringNotification;
use App\Notifications\MembershipRenewalNotification;
use App\Services\CheckInService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * Trial days, auto-renew and the expiry rules (grace period, manager extension).
 */
class TrialRenewalAndExpiryTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026.
        Carbon::setTestNow(Carbon::parse('2026-10-07 09:00', config('app.timezone')));
        config(['gym.reminders.days_before' => [7, 3, 1]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function enableRazorpay(): void
    {
        config(['services.razorpay.key_id' => 'rzp_test_abc', 'services.razorpay.key_secret' => 'secret']);
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_R1', 'amount' => 150000, 'currency' => 'INR'])]);
    }

    private function plan(array $overrides = []): MembershipPlan
    {
        return MembershipPlan::factory()->create($overrides + ['name' => 'Monthly', 'price' => 1500, 'duration_days' => 30]);
    }

    private function membership(User $customer, MembershipPlan $plan, string $start, ?string $end = null, array $overrides = []): Membership
    {
        $s = Carbon::parse($start);

        return Membership::create($overrides + [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'starts_on' => $s,
            'ends_on' => $end ?? $s->copy()->addDays($plan->duration_days - 1),
            'amount_paid' => $plan->price,
            'payment_method' => 'cash',
        ]);
    }

    // ---- plan settings ----------------------------------------------------

    public function test_a_plan_keeps_its_trial_and_grace_days_and_checks_the_range(): void
    {
        $admin = $this->actingAs($this->admin());
        $base = ['name' => 'Gold', 'price' => 2000, 'duration_days' => 30, 'is_featured' => 0, 'is_active' => 1];

        $admin->post(route('admin.plans.store'), $base + ['trial_days' => 7, 'grace_days' => 3])->assertRedirect(route('admin.plans.index'));
        $plan = MembershipPlan::firstOrFail();
        $this->assertSame([7, 3], [$plan->trial_days, $plan->grace_days]);

        $admin->post(route('admin.plans.store'), ['name' => 'Silver'] + $base + ['trial_days' => 91, 'grace_days' => 0])->assertSessionHasErrors('trial_days');
        $admin->post(route('admin.plans.store'), ['name' => 'Bronze'] + $base + ['trial_days' => 0, 'grace_days' => 31])->assertSessionHasErrors('grace_days');

        // Left blank means none.
        $admin->put(route('admin.plans.update', $plan), $base + ['trial_days' => '', 'grace_days' => ''])->assertRedirect();
        $this->assertSame([0, 0], [$plan->refresh()->trial_days, $plan->grace_days]);
    }

    // ---- free trials ------------------------------------------------------

    public function test_a_new_member_can_start_a_free_trial_once(): void
    {
        $customer = $this->customer();
        $plan = $this->plan(['trial_days' => 7]);

        $this->actingAs($customer)->get(route('my-membership'))->assertOk()->assertSee('Try us free')->assertSee('Start 7-day free trial');

        $this->actingAs($customer)->post(route('my-membership.trial'), ['plan_id' => $plan->id])
            ->assertRedirect(route('my-membership'))->assertSessionHas('success');

        $trial = Membership::firstOrFail();
        $this->assertTrue($trial->is_trial);
        $this->assertSame('0.00', $trial->amount_paid);
        $this->assertSame('2026-10-07', $trial->starts_on->toDateString());
        $this->assertSame('2026-10-13', $trial->ends_on->toDateString(), '7 days, both ends counted');
        $this->assertSame('active', $trial->status);
        $this->assertSame(0, Payment::count(), 'a free trial has no receipt');
        $this->assertTrue(AuditLog::where('action', 'membership.trial_started')->exists());

        // The desk lets a trial member in like any other.
        $visit = app(CheckInService::class)->checkIn($customer, $this->admin());
        $this->assertSame($trial->id, $visit->membership_id);

        // Never twice, and the offer is gone.
        $this->actingAs($customer)->get(route('my-membership'))->assertOk()->assertDontSee('Try us free')->assertSee('Free trial');
        $this->actingAs($customer)->post(route('my-membership.trial'), ['plan_id' => $plan->id])->assertSessionHasErrors('trial');
        $this->assertSame(1, Membership::count());
    }

    public function test_someone_who_had_a_membership_before_cannot_take_a_trial(): void
    {
        $customer = $this->customer();
        $plan = $this->plan(['trial_days' => 7]);
        $this->membership($customer, $plan, '2026-01-01', '2026-01-31');

        $this->actingAs($customer)->get(route('my-membership'))->assertDontSee('Try us free');
        $this->actingAs($customer)->post(route('my-membership.trial'), ['plan_id' => $plan->id])->assertSessionHasErrors('trial');
        $this->assertSame(1, Membership::count());
    }

    public function test_only_plans_that_offer_a_trial_and_are_active_can_be_tried(): void
    {
        $customer = $this->customer();
        $none = $this->plan(['name' => 'No trial', 'trial_days' => 0]);
        $retired = $this->plan(['name' => 'Retired', 'trial_days' => 7, 'is_active' => false]);

        $this->actingAs($customer)->post(route('my-membership.trial'), ['plan_id' => $none->id])->assertSessionHasErrors('trial');
        $this->actingAs($customer)->post(route('my-membership.trial'), ['plan_id' => $retired->id])->assertSessionHasErrors('trial');
        $this->assertSame(0, Membership::count());
    }

    public function test_staff_can_start_a_trial_from_the_sell_form_and_the_rules_still_apply(): void
    {
        $plan = $this->plan(['trial_days' => 5]);
        $newbie = $this->customer();
        $regular = $this->customer();
        $this->membership($regular, $plan, '2026-01-01', '2026-01-31');
        $admin = $this->actingAs($this->admin());

        $admin->get(route('admin.memberships.create'))->assertOk()->assertSee('free trial instead');

        $admin->post(route('admin.memberships.trial'), ['customer_id' => $newbie->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-10'])
            ->assertRedirect()->assertSessionHas('success');

        $trial = Membership::where('customer_id', $newbie->id)->firstOrFail();
        $this->assertTrue($trial->is_trial);
        $this->assertSame(['2026-10-10', '2026-10-14'], [$trial->starts_on->toDateString(), $trial->ends_on->toDateString()]);
        $this->assertNotNull($trial->created_by);

        $admin->post(route('admin.memberships.trial'), ['customer_id' => $regular->id, 'plan_id' => $plan->id])->assertSessionHasErrors('plan_id');
        $admin->post(route('admin.memberships.trial'), ['customer_id' => $newbie->id, 'plan_id' => $plan->id])->assertSessionHasErrors('plan_id');
        $admin->post(route('admin.memberships.trial'), ['customer_id' => $this->customer()->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-01'])->assertSessionHasErrors('plan_id');
        $this->assertSame(2, Membership::count());
    }

    public function test_trial_permissions(): void
    {
        $plan = $this->plan(['trial_days' => 7]);
        $customer = $this->customer();

        $this->actingAs($this->userWithRole(RoleName::Trainer))->post(route('admin.memberships.trial'), ['customer_id' => $customer->id, 'plan_id' => $plan->id])->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Trainer))->post(route('my-membership.trial'), ['plan_id' => $plan->id])->assertForbidden();
        $this->actingAs($customer)->post(route('admin.memberships.trial'), ['customer_id' => $customer->id, 'plan_id' => $plan->id])->assertForbidden();
        $this->assertSame(0, Membership::count());
    }

    // ---- auto-renew -------------------------------------------------------

    public function test_a_member_can_switch_auto_renew_on_and_off(): void
    {
        $this->enableRazorpay();
        $customer = $this->customer();
        $membership = $this->membership($customer, $this->plan(), '2026-10-01');

        $this->actingAs($customer)->get(route('my-membership'))->assertOk()->assertSee('Auto-renew is off');

        $this->actingAs($customer)->patch(route('my-membership.auto-renew', $membership), ['auto_renew' => 1])->assertSessionHas('success');
        $this->assertTrue($membership->refresh()->auto_renew);
        $this->assertTrue(AuditLog::where('action', 'membership.auto_renew')->exists());

        $this->actingAs($customer)->get(route('my-membership'))->assertSee('Auto-renew is on');

        $this->actingAs($customer)->patch(route('my-membership.auto-renew', $membership), ['auto_renew' => 0])->assertSessionHas('success');
        $this->assertFalse($membership->refresh()->auto_renew);
    }

    public function test_auto_renew_needs_online_payments_and_a_live_membership_and_your_own(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $live = $this->membership($customer, $plan, '2026-10-01');
        $old = $this->membership($customer, $plan, '2026-01-01', '2026-01-30');

        // Razorpay not set up: the switch is not offered and cannot be forced.
        $this->actingAs($customer)->get(route('my-membership'))->assertDontSee('Auto-renew is');
        $this->actingAs($customer)->patch(route('my-membership.auto-renew', $live), ['auto_renew' => 1])->assertSessionHasErrors('auto_renew');

        $this->enableRazorpay();
        $this->actingAs($customer)->patch(route('my-membership.auto-renew', $old), ['auto_renew' => 1])->assertSessionHasErrors('auto_renew');
        $this->actingAs($this->customer())->patch(route('my-membership.auto-renew', $live), ['auto_renew' => 1])->assertNotFound();
        $this->assertFalse($live->refresh()->auto_renew);
    }

    public function test_staff_can_set_auto_renew_when_editing_a_membership(): void
    {
        $membership = $this->membership($this->customer(), $this->plan(), '2026-10-01');

        $this->actingAs($this->admin())->put(route('admin.memberships.update', $membership), [
            'starts_on' => '2026-10-01', 'ends_on' => '2026-10-30', 'amount_paid' => 1500, 'payment_method' => 'cash', 'auto_renew' => 1,
        ])->assertRedirect();

        $this->assertTrue($membership->refresh()->auto_renew);
    }

    public function test_the_reminder_for_an_auto_renew_member_carries_a_ready_to_pay_link(): void
    {
        Notification::fake();
        $this->enableRazorpay();
        $customer = $this->customer();
        $plan = $this->plan();
        $this->membership($customer, $plan, '2026-09-11', '2026-10-10', ['auto_renew' => true]); // ends in 3 days

        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);

        $payment = Payment::where('status', Payment::STATUS_PENDING)->firstOrFail();
        $this->assertSame('2026-10-11', $payment->starts_on->toDateString(), 'the day after the current one ends');
        $this->assertSame('1500.00', $payment->amount);

        Notification::assertSentTo($customer, MembershipRenewalNotification::class, function ($n) use ($payment, $customer) {
            $mail = $n->toMail($customer);

            return $n->payment->is($payment) && $mail->actionUrl === route('my-payments.pay', $payment) && str_contains($mail->subject, 'in 3 days');
        });
        Notification::assertNotSentTo($customer, MembershipExpiringNotification::class);
    }

    public function test_without_auto_renew_or_without_online_payments_the_plain_reminder_goes_out(): void
    {
        Notification::fake();
        $plain = $this->customer();
        $this->membership($plain, $this->plan(['name' => 'A']), '2026-09-11', '2026-10-10');

        $noGateway = $this->customer();
        $this->membership($noGateway, $this->plan(['name' => 'B']), '2026-09-11', '2026-10-10', ['auto_renew' => true]);

        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);

        Notification::assertSentTo($plain, MembershipExpiringNotification::class);
        Notification::assertSentTo($noGateway, MembershipExpiringNotification::class);
        Notification::assertNotSentTo($noGateway, MembershipRenewalNotification::class);
        $this->assertSame(0, Payment::count());
    }

    public function test_a_retired_plan_falls_back_to_the_plain_reminder(): void
    {
        Notification::fake();
        $this->enableRazorpay();
        $customer = $this->customer();
        $this->membership($customer, $this->plan(['is_active' => false]), '2026-09-11', '2026-10-10', ['auto_renew' => true]);

        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);

        Notification::assertSentTo($customer, MembershipExpiringNotification::class);
        $this->assertSame(0, Payment::count());
    }

    public function test_a_dry_run_creates_no_payment_for_auto_renew_members(): void
    {
        Notification::fake();
        $this->enableRazorpay();
        $this->membership($this->customer(), $this->plan(), '2026-09-11', '2026-10-10', ['auto_renew' => true]);

        $this->artisan('gym:send-expiry-reminders', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, Payment::count());
        Notification::assertNothingSent();
    }

    // ---- grace period -----------------------------------------------------

    public function test_the_desk_admits_a_member_during_the_plans_grace_period_but_not_after(): void
    {
        $desk = app(CheckInService::class);
        $staff = $this->admin();
        $plan = $this->plan(['grace_days' => 3]);

        $inGrace = $this->customer();
        $this->membership($inGrace, $plan, '2026-08-07', '2026-10-05'); // ended 2 days ago
        $tooLate = $this->customer();
        $this->membership($tooLate, $plan, '2026-08-07', '2026-10-03'); // ended 4 days ago
        $noGrace = $this->customer();
        $this->membership($noGrace, $this->plan(['name' => 'Strict', 'grace_days' => 0]), '2026-08-07', '2026-10-05');

        $visit = $desk->checkIn($inGrace, $staff);
        $this->assertFalse($visit->was_override, 'grace is a rule, not an override');
        $this->assertNotNull($visit->membership_id);

        foreach ([$tooLate, $noGrace] as $customer) {
            try {
                $desk->checkIn($customer, $staff);
                $this->fail('should have been refused');
            } catch (CheckInException $e) {
                $this->assertStringContainsString('expired', $e->getMessage());
            }
        }
    }

    public function test_the_desk_page_says_when_a_member_is_in_their_grace_period(): void
    {
        $customer = $this->customer(['name' => 'Grace Hopper']);
        $this->membership($customer, $this->plan(['grace_days' => 3]), '2026-08-07', '2026-10-05');

        $this->actingAs($this->admin())->get(route('admin.attendance.index', ['search' => 'Grace Hopper']))
            ->assertOk()->assertSee('grace period until 08 Oct')->assertSee('Check in');
    }

    public function test_a_cancelled_membership_gets_no_grace(): void
    {
        $customer = $this->customer();
        $this->membership($customer, $this->plan(['grace_days' => 5]), '2026-08-07', '2026-10-05', ['cancelled_at' => now()->subDays(10)]);

        $this->expectException(CheckInException::class);
        app(CheckInService::class)->checkIn($customer, $this->admin());
    }

    // ---- manager extension ------------------------------------------------

    public function test_a_manager_can_extend_a_membership_with_a_reason(): void
    {
        $customer = $this->customer();
        $membership = $this->membership($customer, $this->plan(), '2026-10-01'); // ends 30 Oct
        $admin = $this->actingAs($this->admin());

        $admin->get(route('admin.memberships.index', ['search' => $customer->email]))->assertSee('Extend');
        $admin->get(route('admin.memberships.extend.create', $membership))->assertOk()->assertSee('Extend membership');

        $admin->post(route('admin.memberships.extend.store', $membership), ['ends_on' => '2026-11-06', 'reason' => 'Gym closed for repairs'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame('2026-11-06', $membership->refresh()->ends_on->toDateString());

        $log = AuditLog::where('action', 'membership.extended')->firstOrFail();
        $this->assertStringContainsString('Gym closed for repairs', $log->description);
        $this->assertStringContainsString('30 Oct 2026 to 06 Nov 2026', $log->description);
    }

    public function test_extending_an_expired_membership_brings_it_back(): void
    {
        $membership = $this->membership($this->customer(), $this->plan(), '2026-08-01', '2026-08-30');
        $this->assertSame('expired', $membership->status);

        $this->actingAs($this->admin())->post(route('admin.memberships.extend.store', $membership), ['ends_on' => '2026-10-20', 'reason' => 'Was away, our mistake'])->assertSessionHasNoErrors();

        $this->assertSame('active', $membership->refresh()->status);
    }

    public function test_an_extension_needs_a_reason_a_later_day_and_free_days(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $membership = $this->membership($customer, $plan, '2026-10-01'); // ends 30 Oct
        $this->membership($customer, $plan, '2026-11-05', '2026-12-04'); // next one lined up
        $admin = $this->actingAs($this->admin());
        $url = route('admin.memberships.extend.store', $membership);

        $admin->post($url, ['ends_on' => '2026-11-02', 'reason' => ''])->assertSessionHasErrors('reason');
        $admin->post($url, ['ends_on' => '2026-10-30', 'reason' => 'Same day'])->assertSessionHasErrors('ends_on');
        $admin->post($url, ['ends_on' => '2026-10-20', 'reason' => 'Earlier'])->assertSessionHasErrors('ends_on');
        $admin->post($url, ['ends_on' => '2028-01-01', 'reason' => 'Too far'])->assertSessionHasErrors('ends_on');
        $admin->post($url, ['ends_on' => '2026-11-10', 'reason' => 'Into the next one'])->assertSessionHasErrors('ends_on');

        $this->assertSame('2026-10-30', $membership->refresh()->ends_on->toDateString());

        $admin->post($url, ['ends_on' => '2026-11-04', 'reason' => 'Right up to the next one'])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-04', $membership->refresh()->ends_on->toDateString());
    }

    public function test_cancelled_memberships_cannot_be_extended_and_only_permitted_staff_can_extend(): void
    {
        $customer = $this->customer();
        $cancelled = $this->membership($customer, $this->plan(), '2026-10-01', null, ['cancelled_at' => now()]);
        $live = $this->membership($this->customer(), $this->plan(['name' => 'Other']), '2026-10-01');

        $this->actingAs($this->admin())->get(route('admin.memberships.extend.create', $cancelled))->assertNotFound();
        $this->actingAs($this->admin())->post(route('admin.memberships.extend.store', $cancelled), ['ends_on' => '2026-11-30', 'reason' => 'Nope'])->assertNotFound();

        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.memberships.extend.create', $live))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.memberships.extend.store', $live), ['ends_on' => '2026-11-30', 'reason' => 'Please'])->assertForbidden();
        $this->assertSame('2026-10-30', $live->refresh()->ends_on->toDateString());
    }
}
