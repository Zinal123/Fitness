<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\MembershipPlan;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\MembershipRequestDecidedNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Members ask to pause, cancel or be refunded; staff approve or decline (C15). */
class MembershipRequestTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00', config('app.timezone')));

        config([
            'services.razorpay.key_id' => 'rzp_test_abc',
            'services.razorpay.key_secret' => 'test_key_secret',
            'gym.freeze.min_days' => 3,
            'gym.freeze.max_days_per_freeze' => 30,
            'gym.freeze.max_days_total' => 60,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function plan(): MembershipPlan
    {
        return MembershipPlan::where('name', 'Monthly')->first() ?? MembershipPlan::factory()->create(['name' => 'Monthly', 'price' => 1500, 'duration_days' => 90, 'grace_days' => 0]);
    }

    private function membership(User $member, array $o = []): Membership
    {
        return Membership::create($o + [
            'customer_id' => $member->id, 'plan_id' => $this->plan()->id,
            'starts_on' => '2026-11-01', 'ends_on' => '2027-01-29', 'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
    }

    private function payment(User $member, ?Membership $membership = null, array $o = []): Payment
    {
        return Payment::create($o + [
            'customer_id' => $member->id, 'membership_id' => $membership?->id, 'plan_id' => $this->plan()->id, 'amount' => 1500, 'method' => 'cash',
            'status' => Payment::STATUS_PAID, 'description' => 'Monthly membership', 'receipt_number' => 'RCPT-2026-'.str_pad((string) (Payment::count() + 1), 6, '0', STR_PAD_LEFT), 'paid_at' => '2026-11-01 09:00:00',
        ]);
    }

    private function ask(User $member, array $data)
    {
        return $this->actingAs($member)->from(route('my-membership.requests'))->post(route('my-membership.requests.store'), $data + ['reason' => 'Knee injury, resting for a bit']);
    }

    private function pauseRequest(User $member, array $o = []): MembershipRequest
    {
        $membership = $this->membership($member);
        $this->ask($member, $o + ['type' => 'pause', 'membership_id' => $membership->id, 'starts_on' => '2026-12-05', 'days' => 10])->assertSessionHasNoErrors();

        return MembershipRequest::latest('id')->firstOrFail();
    }

    private function approve(MembershipRequest $request, array $data = [], ?User $by = null)
    {
        $defaults = match ($request->type) {
            'pause' => ['starts_on' => '2026-12-05', 'days' => 10],
            'refund' => ['amount' => '1500', 'method' => 'cash'],
            default => [],
        };

        return $this->actingAs($by ?? $this->admin())->from(route('admin.membership-requests.index'))->post(route('admin.membership-requests.approve', $request), $data + $defaults);
    }

    private function decline(MembershipRequest $request, string $note = 'Please come and talk to us first', ?User $by = null)
    {
        return $this->actingAs($by ?? $this->admin())->from(route('admin.membership-requests.index'))->post(route('admin.membership-requests.decline', $request), ['note' => $note]);
    }

    private function revoke(string ...$permissions): void
    {
        Role::findByName('admin')->revokePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ---- the member asks -------------------------------------------------------------------------------------

    public function test_the_member_page_offers_what_can_be_asked_for(): void
    {
        $member = $this->customer();
        $this->payment($member, $this->membership($member));

        $this->actingAs($member)->get(route('my-membership'))->assertOk()->assertSee(route('my-membership.requests'), false);
        $this->actingAs($member)->get(route('my-membership.requests'))->assertOk()
            ->assertSee('Pause my membership')->assertSee('Cancel my membership')->assertSee('Ask for a refund')->assertSee('Nothing changes until it is approved');
    }

    public function test_a_member_with_nothing_is_told_so(): void
    {
        $this->actingAs($this->customer())->get(route('my-membership.requests'))->assertOk()->assertSee('nothing to pause, cancel or refund')->assertDontSee('Ask to pause');
    }

    public function test_asking_to_pause_changes_nothing_yet(): void
    {
        $member = $this->customer();
        $request = $this->pauseRequest($member);

        $this->assertSame('pending', $request->status);
        $this->assertSame(10, $request->days);
        $this->assertSame('2026-12-05', $request->starts_on->toDateString());
        $this->assertSame(0, MembershipFreeze::count());
        $this->assertSame('2027-01-29', $request->membership->fresh()->ends_on->toDateString());
        $this->actingAs($member)->get(route('my-membership.requests'))->assertSee('Waiting for the gym')->assertSee('10 days from 05 Dec 2026');
    }

    public function test_the_reason_is_encrypted_and_never_in_the_log(): void
    {
        $this->pauseRequest($this->customer(), ['reason' => 'Recovering from surgery on my knee']);

        $this->assertStringNotContainsString('surgery', DB::table('membership_requests')->value('reason'));
        $this->assertStringNotContainsString('surgery', AuditLog::all()->toJson());
        $this->assertNotNull(AuditLog::where('action', 'membership_request.sent')->first());
    }

    public function test_a_pause_request_follows_the_same_rules_as_the_front_desk(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $pause = ['type' => 'pause', 'membership_id' => $membership->id, 'starts_on' => '2026-12-05', 'days' => 10];

        $this->ask($member, ['days' => 2] + $pause)->assertSessionHasErrors(['days' => 'A freeze must last between 3 and 30 days.']);
        $this->ask($member, ['days' => 31] + $pause)->assertSessionHasErrors('days');
        $this->ask($member, ['starts_on' => '2026-11-29'] + $pause)->assertSessionHasErrors(['days' => 'A freeze cannot start in the past.']);
        $this->ask($member, ['starts_on' => '2027-03-01'] + $pause)->assertSessionHasErrors('days');
        $this->ask($member, ['starts_on' => null] + $pause)->assertSessionHasErrors('days');

        $this->assertSame(0, MembershipRequest::count());
    }

    public function test_an_ended_or_cancelled_membership_cannot_be_cancelled_or_paused(): void
    {
        $member = $this->customer();
        $ended = $this->membership($member, ['starts_on' => '2026-08-01', 'ends_on' => '2026-10-31']);
        $cancelled = $this->membership($member, ['cancelled_at' => now()]);

        $this->ask($member, ['type' => 'cancel', 'membership_id' => $ended->id])->assertSessionHasErrors('request');
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $cancelled->id])->assertSessionHasErrors('request');
        $this->ask($member, ['type' => 'pause', 'membership_id' => $ended->id, 'starts_on' => '2026-12-05', 'days' => 5])->assertSessionHasErrors('days');
        $this->assertSame(0, MembershipRequest::count());
    }

    public function test_a_refund_request_cannot_ask_for_more_than_is_left(): void
    {
        $member = $this->customer();
        $payment = $this->payment($member);
        Refund::create(['payment_id' => $payment->id, 'customer_id' => $member->id, 'amount' => 1000, 'method' => 'cash', 'reason' => 'part', 'refunded_at' => now()]);

        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id, 'amount' => '600'])->assertSessionHasErrors('amount');
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id, 'amount' => '-5'])->assertSessionHasErrors('amount');
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id, 'amount' => '500'])->assertSessionHasNoErrors();

        $full = $this->payment($member);
        Refund::create(['payment_id' => $full->id, 'customer_id' => $member->id, 'amount' => 1500, 'method' => 'cash', 'reason' => 'all', 'refunded_at' => now()]);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $full->id])->assertSessionHasErrors('payment_id');

        $pending = $this->payment($member, null, ['status' => Payment::STATUS_FAILED, 'paid_at' => null]);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $pending->id])->assertSessionHasErrors('payment_id');
    }

    public function test_a_member_cannot_ask_about_someone_elses_membership_or_payment(): void
    {
        $other = $this->customer();
        $theirs = $this->membership($other);
        $theirPayment = $this->payment($other, $theirs);
        $member = $this->customer();

        $this->ask($member, ['type' => 'cancel', 'membership_id' => $theirs->id])->assertSessionHasErrors('membership_id');
        $this->ask($member, ['type' => 'pause', 'membership_id' => $theirs->id, 'starts_on' => '2026-12-05', 'days' => 5])->assertSessionHasErrors('membership_id');
        $this->ask($member, ['type' => 'refund', 'payment_id' => $theirPayment->id])->assertSessionHasErrors('payment_id');

        $this->assertSame(0, MembershipRequest::count());
        $this->actingAs($member)->get(route('my-membership.requests'))->assertDontSee('up to');
    }

    public function test_the_form_is_validated(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);

        $this->ask($member, ['type' => 'refund_me_now'])->assertSessionHasErrors('type');
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $membership->id, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $membership->id, 'reason' => str_repeat('x', 501)])->assertSessionHasErrors('reason');
        $this->ask($member, ['type' => 'cancel'])->assertSessionHasErrors('membership_id');
    }

    public function test_the_same_thing_cannot_be_asked_twice_while_it_waits(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $cancel = ['type' => 'cancel', 'membership_id' => $membership->id];

        $this->ask($member, $cancel)->assertSessionHasNoErrors();
        $this->ask($member, $cancel)->assertSessionHasErrors('request');
        $this->assertSame(1, MembershipRequest::count());

        // a different kind of request is fine
        $this->ask($member, ['type' => 'pause', 'membership_id' => $membership->id, 'starts_on' => '2026-12-05', 'days' => 5])->assertSessionHasNoErrors();

        // once answered, it can be asked again
        $this->decline(MembershipRequest::where('type', 'cancel')->first());
        $this->ask($member, $cancel)->assertSessionHasNoErrors();
    }

    public function test_a_member_can_withdraw_a_waiting_request_but_only_their_own(): void
    {
        $member = $this->customer();
        $request = $this->pauseRequest($member);

        $this->actingAs($this->customer())->post(route('my-membership.requests.withdraw', $request))->assertNotFound();
        $this->assertSame('pending', $request->fresh()->status);

        $this->actingAs($member)->post(route('my-membership.requests.withdraw', $request))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $request->fresh()->status);

        // staff can no longer carry it out
        $this->approve($request)->assertSessionHasErrors('request');
        $this->assertSame(0, MembershipFreeze::count());

        // and it cannot be withdrawn twice
        $this->actingAs($member)->from(route('my-membership.requests'))->post(route('my-membership.requests.withdraw', $request))->assertSessionHasErrors('request');
    }

    public function test_an_expired_member_can_still_ask_for_a_refund(): void
    {
        $member = $this->customer();
        $old = $this->membership($member, ['starts_on' => '2026-08-01', 'ends_on' => '2026-09-30']);
        $payment = $this->payment($member, $old);

        $this->actingAs($member)->get(route('my-schedule'))->assertRedirect(route('my-membership'));
        $this->actingAs($member)->get(route('my-membership.requests'))->assertOk()->assertSee('Ask for a refund')->assertDontSee('Ask to pause');
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id])->assertSessionHasNoErrors();
    }

    public function test_the_member_permission_to_ask_is_enforced(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        Role::findByName('customer')->revokePermissionTo('my_membership.request');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($member)->get(route('my-membership.requests'))->assertOk()->assertDontSee('Ask to cancel');
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $membership->id])->assertForbidden();
        $this->assertSame(0, MembershipRequest::count());
    }

    // ---- staff ------------------------------------------------------------------------------------------------

    public function test_staff_see_the_waiting_requests_oldest_first_and_the_menu_counts_them(): void
    {
        $first = $this->customer(['name' => 'Early Esha']);
        $this->ask($first, ['type' => 'cancel', 'membership_id' => $this->membership($first)->id, 'reason' => 'Moving to another city']);
        Carbon::setTestNow(now()->addHour());
        $second = $this->customer(['name' => 'Later Lalit']);
        $this->ask($second, ['type' => 'refund', 'payment_id' => $this->payment($second)->id]);

        $page = $this->actingAs($this->admin())->get(route('admin.membership-requests.index'));
        $page->assertOk()->assertSeeInOrder(['Early Esha', 'Later Lalit'])->assertSee('Moving to another city')->assertSee('Waiting (2)')->assertSeeInOrder(['Requests', '2']);

        $this->actingAs($this->admin())->get(route('admin.membership-requests.index', ['type' => 'refund']))->assertSee('Later Lalit')->assertDontSee('Early Esha');
        $this->actingAs($this->admin())->get(route('admin.membership-requests.index', ['tab' => 'done']))->assertSee('Nothing answered yet.')->assertDontSee('Early Esha');
        $this->actingAs($this->admin())->get(route('admin.membership-requests.index', ['tab' => 'nope']))->assertSessionHasErrors('tab');
    }

    public function test_approving_a_pause_freezes_the_membership_and_tells_the_member(): void
    {
        Notification::fake();
        $member = $this->customer();
        $admin = $this->admin();
        $request = $this->pauseRequest($member);

        $this->approve($request, ['note' => 'Get well soon'], $admin)->assertSessionHasNoErrors()->assertSessionHas('success');

        $freeze = MembershipFreeze::firstOrFail();
        $this->assertSame('2026-12-05', $freeze->starts_on->toDateString());
        $this->assertSame(10, $freeze->days);
        $this->assertSame('Asked for by the member', $freeze->reason);
        $this->assertSame('2027-02-08', $request->membership->fresh()->ends_on->toDateString());

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($admin->id, $request->decided_by);
        $this->assertSame('Get well soon', $request->staff_note);
        $this->assertStringNotContainsString('Get well', DB::table('membership_requests')->value('staff_note'));

        Notification::assertSentTo($member, MembershipRequestDecidedNotification::class, function ($n) use ($member) {
            $text = implode(' ', $n->toMail($member)->introLines);

            return str_contains($text, 'approved your request to pause') && str_contains($text, 'Get well soon');
        });
        $this->actingAs($member)->get(route('my-membership.requests'))->assertSee('Approved')->assertSee('The gym: Get well soon');
    }

    public function test_staff_can_change_the_days_or_start_when_approving(): void
    {
        $request = $this->pauseRequest($this->customer());

        $this->approve($request, ['starts_on' => '2026-12-10', 'days' => 7])->assertSessionHasNoErrors();

        $freeze = MembershipFreeze::firstOrFail();
        $this->assertSame('2026-12-10', $freeze->starts_on->toDateString());
        $this->assertSame(7, $freeze->days);
    }

    public function test_when_the_rules_no_longer_allow_it_the_request_keeps_waiting(): void
    {
        Notification::fake();
        $member = $this->customer();
        $request = $this->pauseRequest($member);
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00', config('app.timezone')));

        // the date the member asked for has passed
        $this->approve($request)->assertSessionHasErrors(['request' => 'A freeze cannot start in the past.']);

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0, MembershipFreeze::count());
        Notification::assertNothingSent();

        // the form offers today instead of the old date
        $this->actingAs($this->admin())->get(route('admin.membership-requests.index'))->assertSee('name="starts_on" value="2026-12-08"', false);
        $this->approve($request, ['starts_on' => '2026-12-08'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_approving_a_cancel_ends_the_membership_without_refunding(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $this->payment($member, $membership);
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $membership->id]);

        $this->approve(MembershipRequest::first())->assertSessionHasNoErrors();

        $this->assertNotNull($membership->fresh()->cancelled_at);
        $this->assertSame(0, Refund::count());
        $this->assertNotNull(AuditLog::where('action', 'membership.cancelled')->first());
    }

    public function test_cancelling_something_already_cancelled_is_refused_and_can_be_declined(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $this->ask($member, ['type' => 'cancel', 'membership_id' => $membership->id]);
        $membership->update(['cancelled_at' => now()]);
        $request = MembershipRequest::first();

        $this->approve($request)->assertSessionHasErrors('request');
        $this->assertSame('pending', $request->fresh()->status);
        $this->decline($request, 'It was already cancelled at the desk')->assertSessionHasNoErrors();
        $this->assertSame('declined', $request->fresh()->status);
    }

    public function test_approving_a_desk_refund_pays_back_the_amount_staff_choose(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $payment = $this->payment($member, $membership);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id]);
        $request = MembershipRequest::first();

        $this->approve($request, ['amount' => '700', 'method' => null])->assertSessionHasErrors('method');
        $this->assertSame('pending', $request->fresh()->status);

        $this->approve($request, ['amount' => '700', 'method' => 'upi', 'cancel_membership' => '1'])->assertSessionHasNoErrors();

        $refund = Refund::firstOrFail();
        $this->assertSame('700.00', $refund->amount);
        $this->assertSame('upi', $refund->method);
        $this->assertSame('Asked for by the member', $refund->reason);
        $this->assertSame($refund->id, $request->fresh()->refund_id);
        $this->assertNotNull($membership->fresh()->cancelled_at);
        $this->actingAs($member)->get(route('my-membership.requests'))->assertSee('Refunded');
    }

    public function test_a_refund_without_the_cancel_box_leaves_the_membership_running(): void
    {
        $member = $this->customer();
        $membership = $this->membership($member);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $this->payment($member, $membership)->id, 'amount' => '300']);

        $this->approve(MembershipRequest::first(), ['amount' => '300'])->assertSessionHasNoErrors();

        $this->assertNull($membership->fresh()->cancelled_at);
        $this->assertSame('300.00', Refund::firstOrFail()->amount);
    }

    public function test_a_refund_larger_than_what_is_left_is_refused_and_nothing_is_paid(): void
    {
        $member = $this->customer();
        $this->ask($member, ['type' => 'refund', 'payment_id' => $this->payment($member)->id]);
        $request = MembershipRequest::first();

        $this->approve($request, ['amount' => '1600'])->assertSessionHasErrors('request');

        $this->assertSame(0, Refund::count());
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_an_online_payment_goes_back_through_razorpay(): void
    {
        Http::fake(['api.razorpay.com/v1/payments/pay_TEST1/refund' => Http::response(['id' => 'rfnd_TEST1', 'status' => 'processed'])]);
        $member = $this->customer();
        $payment = $this->payment($member, null, ['method' => 'online', 'gateway' => 'razorpay', 'gateway_payment_id' => 'pay_TEST1', 'gateway_order_id' => 'order_TEST1']);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id]);

        $this->approve(MembershipRequest::first(), ['method' => null])->assertSessionHasNoErrors();

        $this->assertSame('razorpay', Refund::firstOrFail()->method);
        Http::assertSentCount(1);
    }

    public function test_when_razorpay_refuses_nothing_is_recorded_and_the_request_waits(): void
    {
        Notification::fake();
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'Not enough balance']], 400)]);
        $member = $this->customer();
        $payment = $this->payment($member, null, ['method' => 'online', 'gateway' => 'razorpay', 'gateway_payment_id' => 'pay_TEST1', 'gateway_order_id' => 'order_TEST1']);
        $this->ask($member, ['type' => 'refund', 'payment_id' => $payment->id]);
        $request = MembershipRequest::first();

        $this->approve($request, ['method' => null])->assertSessionHasErrors('request');

        $this->assertSame(0, Refund::count());
        $this->assertSame('pending', $request->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_the_same_request_cannot_be_carried_out_twice(): void
    {
        $member = $this->customer();
        $this->ask($member, ['type' => 'refund', 'payment_id' => $this->payment($member)->id, 'amount' => '500']);
        $request = MembershipRequest::first();

        $this->approve($request, ['amount' => '500'])->assertSessionHasNoErrors();
        $this->approve($request, ['amount' => '500'])->assertSessionHasErrors(['request' => 'Someone else already handled this request.']);
        $this->decline($request)->assertSessionHasErrors('request');

        $this->assertSame(1, Refund::count());
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_a_request_being_processed_cannot_be_taken_by_someone_else(): void
    {
        $request = $this->pauseRequest($this->customer());
        MembershipRequest::whereKey($request->id)->update(['status' => 'processing']);

        $this->approve($request)->assertSessionHasErrors('request');

        $this->assertSame(0, MembershipFreeze::count());
        $this->actingAs($this->admin())->get(route('admin.membership-requests.index'))->assertSee('Being processed right now.');
    }

    public function test_declining_needs_a_note_and_changes_nothing_else(): void
    {
        Notification::fake();
        $member = $this->customer();
        $request = $this->pauseRequest($member);

        $this->decline($request, '')->assertSessionHasErrors('note');
        $this->decline($request, 'We cannot pause during the offer period')->assertSessionHasNoErrors();

        $this->assertSame('declined', $request->fresh()->status);
        $this->assertSame(0, MembershipFreeze::count());
        Notification::assertSentTo($member, MembershipRequestDecidedNotification::class, function ($n) use ($member) {
            return str_contains(implode(' ', $n->toMail($member)->introLines), 'declined your request');
        });
        $this->actingAs($this->admin())->get(route('admin.membership-requests.index', ['tab' => 'done']))->assertSee('We cannot pause during the offer period');
    }

    public function test_a_mail_problem_does_not_undo_the_decision(): void
    {
        $member = $this->customer();
        $request = $this->pauseRequest($member);
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail down'));

        $this->approve($request)->assertSessionHasNoErrors();

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(1, MembershipFreeze::count());
    }

    // ---- who may do what ------------------------------------------------------------------------------------------

    public function test_the_default_permissions(): void
    {
        $this->assertTrue($this->admin()->can('membership_requests.view'));
        $this->assertTrue($this->admin()->can('membership_requests.decide'));
        $this->assertTrue($this->customer()->can('my_membership.request'));
        $this->assertFalse($this->userWithRole(RoleName::Trainer)->can('membership_requests.view'));
        $this->assertFalse($this->customer()->can('membership_requests.view'));
    }

    public function test_members_and_trainers_cannot_use_the_staff_queue(): void
    {
        $request = $this->pauseRequest($this->customer());

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('admin.membership-requests.index'))->assertForbidden();
            $this->approve($request, [], $user)->assertForbidden();
            $this->decline($request, 'No thanks', $user)->assertForbidden();
        }

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_deciding_does_not_give_the_power_to_do_the_thing_itself(): void
    {
        $member = $this->customer();
        $this->ask($member, ['type' => 'refund', 'payment_id' => $this->payment($member)->id]);
        $refund = MembershipRequest::first();
        $pause = $this->pauseRequest($this->customer());
        $other = $this->customer();
        $this->ask($other, ['type' => 'cancel', 'membership_id' => $this->membership($other)->id]);
        $cancel = MembershipRequest::where('type', 'cancel')->first();

        $this->revoke('payments.refund', 'memberships.freeze', 'memberships.edit');
        $staff = $this->admin();

        $this->approve($refund, [], $staff)->assertForbidden();
        $this->approve($pause, [], $staff)->assertForbidden();
        $this->approve($cancel, [], $staff)->assertForbidden();
        $this->assertSame(0, Refund::count());
        $this->assertSame(0, MembershipFreeze::count());

        $this->actingAs($staff)->get(route('admin.membership-requests.index'))->assertSee('Approving this needs the permission');
        $this->decline($refund, 'Ask the owner', $staff)->assertSessionHasNoErrors();
    }

    public function test_staff_who_may_only_view_see_no_buttons(): void
    {
        $request = $this->pauseRequest($this->customer());
        $this->revoke('membership_requests.decide');
        $viewer = $this->admin();

        $this->actingAs($viewer)->get(route('admin.membership-requests.index'))->assertOk()->assertDontSee('admin/membership-requests/'.$request->id.'/approve', false);
        $this->approve($request, [], $viewer)->assertForbidden();
        $this->decline($request, 'No thanks', $viewer)->assertForbidden();
    }
}
