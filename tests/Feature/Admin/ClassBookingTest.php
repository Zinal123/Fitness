<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\ClassBookingPromotedNotification;
use App\Notifications\ClassReminderNotification;
use App\Notifications\ClassSessionCancelledNotification;
use App\Services\ClassBookingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Group classes: the timetable, booking with a waitlist, cancelling, marking who came, and reminders.
 */
class ClassBookingTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Monday 19 Oct 2026, 10:00.
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A customer with a membership running 1 Oct to 30 Nov. */
    private function member(array $membership = []): User
    {
        $customer = $this->customer();
        $this->giveMembership($customer, $membership);

        return $customer;
    }

    private function giveMembership(User $customer, array $overrides = []): Membership
    {
        return Membership::create(array_merge([
            'customer_id' => $customer->id,
            'plan_id' => MembershipPlan::factory()->create()->id,
            'starts_on' => '2026-10-01',
            'ends_on' => '2026-11-30',
            'amount_paid' => 1500,
            'payment_method' => 'cash',
        ], $overrides));
    }

    /** A session tomorrow at 07:00 (more than the late-cancel window away) with the given number of places. */
    private function makeSession(int $capacity = 2, string $start = '2026-10-20 07:00'): ClassSession
    {
        $class = GymClass::factory()->create(['capacity' => $capacity]);

        return ClassSession::factory()->create([
            'gym_class_id' => $class->id,
            'starts_at' => Carbon::parse($start, config('app.timezone')),
            'ends_at' => Carbon::parse($start, config('app.timezone'))->addHour(),
        ]);
    }

    private function service(): ClassBookingService
    {
        return app(ClassBookingService::class);
    }

    private function book(User $customer, ClassSession $session): ClassBooking
    {
        return $this->service()->book($customer, $session, $customer);
    }

    // ---- access -----------------------------------------------------------

    public function test_only_the_right_roles_reach_the_class_pages(): void
    {
        $session = $this->makeSession();

        $this->get(route('admin.classes.index'))->assertRedirect(route('login'));
        $this->get(route('my-classes'))->assertRedirect(route('login'));

        $customer = $this->customer();
        $this->actingAs($customer)->get(route('admin.classes.index'))->assertForbidden();
        $this->get(route('admin.sessions.show', $session))->assertForbidden();
        $this->get(route('my-classes'))->assertOk();

        $trainer = $this->userWithRole(RoleName::Trainer);
        $this->actingAs($trainer)->get(route('admin.classes.index'))->assertOk();
        $this->get(route('admin.sessions.show', $session))->assertOk();
        $this->get(route('admin.classes.create'))->assertForbidden();
        $this->patch(route('admin.sessions.cancel', $session))->assertForbidden();
        $this->get(route('my-classes'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.classes.create'))->assertOk();
        $this->get(route('admin.sessions.index'))->assertOk();
    }

    // ---- timetable --------------------------------------------------------

    public function test_an_admin_creates_a_class_and_adds_weekly_sessions(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $this->actingAs($this->admin());

        $this->post(route('admin.classes.store'), [
            'name' => 'Morning Yoga', 'trainer_id' => $trainer->id, 'capacity' => 12, 'duration_minutes' => 45, 'is_active' => 1,
        ])->assertRedirect(route('admin.classes.index'));

        $class = GymClass::firstWhere('name', 'Morning Yoga');
        $this->assertSame($trainer->id, $class->trainer_id);

        $this->get(route('admin.classes.edit', $class))->assertOk()->assertSee('Morning Yoga');
        $this->put(route('admin.classes.update', $class), [
            'name' => 'Sunrise Yoga', 'trainer_id' => $trainer->id, 'capacity' => 12, 'duration_minutes' => 45, 'is_active' => 1,
        ])->assertRedirect(route('admin.classes.index'));
        $this->assertSame('Sunrise Yoga', $class->fresh()->name);
        $class->update(['name' => 'Morning Yoga']);

        $this->post(route('admin.classes.sessions.store', $class), ['date' => '2026-10-21', 'time' => '06:30', 'weeks' => 3])->assertRedirect();

        $sessions = $class->sessions()->orderBy('starts_at')->get();
        $this->assertCount(3, $sessions);
        $this->assertSame('2026-10-21 06:30', $sessions[0]->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-04 06:30', $sessions[2]->starts_at->format('Y-m-d H:i'));
        $this->assertSame('07:15', $sessions[0]->ends_at->format('H:i'));

        // Adding the same ones again does not duplicate them.
        $this->post(route('admin.classes.sessions.store', $class), ['date' => '2026-10-21', 'time' => '06:30', 'weeks' => 3]);
        $this->assertSame(3, $class->sessions()->count());
    }

    public function test_the_trainer_must_be_an_active_trainer_and_sessions_cannot_start_in_the_past(): void
    {
        $this->actingAs($this->admin());
        $customer = $this->customer();

        $this->post(route('admin.classes.store'), ['name' => 'X', 'trainer_id' => $customer->id, 'capacity' => 5, 'duration_minutes' => 30, 'is_active' => 1])
            ->assertSessionHasErrors('trainer_id');

        $class = GymClass::factory()->create();
        $this->post(route('admin.classes.sessions.store', $class), ['date' => '2026-10-19', 'time' => '09:00', 'weeks' => 1])
            ->assertSessionHasErrors('time');
        $this->assertSame(0, $class->sessions()->count());
    }

    public function test_a_class_with_sessions_cannot_be_deleted(): void
    {
        $session = $this->makeSession();
        $this->actingAs($this->admin())->delete(route('admin.classes.destroy', $session->gymClass))->assertSessionHas('error');
        $this->assertNotNull(GymClass::find($session->gym_class_id));

        $empty = GymClass::factory()->create();
        $this->delete(route('admin.classes.destroy', $empty))->assertSessionHas('success');
        $this->assertNull(GymClass::find($empty->id));
    }

    // ---- booking ----------------------------------------------------------

    public function test_a_member_books_through_the_portal(): void
    {
        $session = $this->makeSession();
        $member = $this->member();

        $this->actingAs($member)->post(route('my-classes.book', $session))->assertSessionHas('success');

        $booking = ClassBooking::first();
        $this->assertSame(ClassBooking::BOOKED, $booking->status);
        $this->assertSame($member->id, $booking->customer_id);

        $this->get(route('my-classes'))->assertOk()->assertSee($session->gymClass->name)->assertSee('Booked');
    }

    public function test_booking_the_same_session_twice_is_refused(): void
    {
        $session = $this->makeSession();
        $member = $this->member();

        $this->book($member, $session);

        $this->expectExceptionMessage('already have a place');
        $this->book($member, $session);
    }

    public function test_a_full_session_puts_the_next_member_on_the_waitlist(): void
    {
        $session = $this->makeSession(capacity: 1);
        [$first, $second] = [$this->member(), $this->member()];

        $this->assertSame(ClassBooking::BOOKED, $this->book($first, $session)->status);
        $this->assertSame(ClassBooking::WAITLISTED, $this->book($second, $session)->status);

        $this->actingAs($second)->get(route('my-classes'))->assertSee('Waitlist #1');
    }

    public function test_cancelling_a_place_promotes_the_longest_waiting_member_and_emails_them(): void
    {
        Notification::fake();
        $session = $this->makeSession(capacity: 1);
        [$first, $second, $third] = [$this->member(), $this->member(), $this->member()];

        $firstBooking = $this->book($first, $session);
        $this->book($second, $session);
        $this->book($third, $session);

        $this->actingAs($first)->delete(route('my-classes.cancel', $firstBooking))->assertSessionHas('success');

        $this->assertSame(ClassBooking::CANCELLED, $firstBooking->fresh()->status);
        $this->assertFalse($firstBooking->fresh()->late_cancel);
        $this->assertSame(ClassBooking::BOOKED, ClassBooking::where('customer_id', $second->id)->first()->status);
        $this->assertSame(ClassBooking::WAITLISTED, ClassBooking::where('customer_id', $third->id)->first()->status);

        Notification::assertSentTo($second, ClassBookingPromotedNotification::class);
        Notification::assertNotSentTo($third, ClassBookingPromotedNotification::class);
    }

    public function test_cancelling_a_waitlist_spot_does_not_promote_anyone(): void
    {
        Notification::fake();
        $session = $this->makeSession(capacity: 1);
        [$first, $second, $third] = [$this->member(), $this->member(), $this->member()];

        $this->book($first, $session);
        $waiting = $this->book($second, $session);
        $this->book($third, $session);

        $this->service()->cancel($waiting, $second);

        $this->assertSame(ClassBooking::BOOKED, ClassBooking::where('customer_id', $first->id)->first()->status);
        $this->assertSame(ClassBooking::WAITLISTED, ClassBooking::where('customer_id', $third->id)->first()->status);
        Notification::assertNothingSent();
    }

    public function test_a_promotion_skips_a_member_whose_membership_has_lapsed(): void
    {
        Notification::fake();
        $session = $this->makeSession(capacity: 1, start: '2026-10-25 07:00');
        $first = $this->member();
        $lapsing = $this->member(['ends_on' => '2026-10-30']);
        $steady = $this->member();

        $booking = $this->book($first, $session);
        $this->book($lapsing, $session);
        $this->book($steady, $session);

        // The waiting member's membership is cancelled before a place opens.
        Membership::where('customer_id', $lapsing->id)->update(['cancelled_at' => now()]);

        $this->service()->cancel($booking, $first);

        $this->assertSame(ClassBooking::WAITLISTED, ClassBooking::where('customer_id', $lapsing->id)->first()->status);
        $this->assertSame(ClassBooking::BOOKED, ClassBooking::where('customer_id', $steady->id)->first()->status);
    }

    public function test_cancelling_close_to_the_start_is_recorded_as_late(): void
    {
        $session = $this->makeSession(start: '2026-10-19 11:00'); // one hour away
        $member = $this->member();
        $booking = $this->book($member, $session);

        $this->service()->cancel($booking, $member);

        $this->assertTrue($booking->fresh()->late_cancel);
    }

    public function test_a_session_that_has_started_cannot_be_booked_or_cancelled(): void
    {
        $member = $this->member();
        $session = $this->makeSession(start: '2026-10-20 07:00');
        $booking = $this->book($member, $session);

        Carbon::setTestNow(Carbon::parse('2026-10-20 07:30', config('app.timezone')));

        try {
            $this->service()->cancel($booking, $member);
            $this->fail('cancel should have been refused');
        } catch (\App\Exceptions\ClassBookingException $e) {
            $this->assertStringContainsString('already started', $e->getMessage());
        }

        $this->expectExceptionMessage('already started');
        $this->book($this->member(), $session);
    }

    public function test_only_members_with_a_membership_covering_the_day_can_book(): void
    {
        $session = $this->makeSession(start: '2026-12-05 07:00');

        $none = $this->customer();
        $expiresFirst = $this->member(); // ends 30 Nov, before the session
        $frozen = $this->member(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
        $cancelled = $this->member(['cancelled_at' => now()]);
        $inactive = $this->member();
        $inactive->update(['is_active' => false]);

        MembershipFreeze::create([
            'membership_id' => $frozen->memberships()->first()->id,
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-10', 'days' => 10,
        ]);

        foreach ([$none, $expiresFirst, $frozen, $cancelled, $inactive] as $who) {
            try {
                $this->book($who, $session);
                $this->fail("{$who->name} should not have been able to book");
            } catch (\App\Exceptions\ClassBookingException) {
                $this->assertSame(0, ClassBooking::where('customer_id', $who->id)->count());
            }
        }

        $this->assertSame(0, ClassBooking::count());
    }

    public function test_staff_cannot_be_booked_into_a_class(): void
    {
        $this->expectException(\App\Exceptions\ClassBookingException::class);
        $this->service()->book($this->admin(), $this->makeSession(), $this->admin());
    }

    public function test_a_customer_cannot_cancel_someone_elses_booking(): void
    {
        $session = $this->makeSession();
        $owner = $this->member();
        $booking = $this->book($owner, $session);

        $this->actingAs($this->member())->delete(route('my-classes.cancel', $booking))->assertNotFound();
        $this->assertSame(ClassBooking::BOOKED, $booking->fresh()->status);
    }

    public function test_staff_can_book_a_member_in_and_cancel_their_place(): void
    {
        $session = $this->makeSession();
        $member = $this->member();
        $this->actingAs($this->admin());

        $this->post(route('admin.bookings.store', $session), ['customer_id' => $member->id])->assertSessionHas('success');
        $booking = ClassBooking::first();
        $this->assertSame(ClassBooking::BOOKED, $booking->status);

        $this->get(route('admin.sessions.show', $session))->assertOk()->assertSee($member->name);

        $this->delete(route('admin.bookings.destroy', $booking))->assertSessionHas('success');
        $this->assertSame(ClassBooking::CANCELLED, $booking->fresh()->status);
    }

    // ---- cancelling and resizing a session --------------------------------

    public function test_cancelling_a_session_releases_everyone_and_tells_them(): void
    {
        Notification::fake();
        $session = $this->makeSession(capacity: 1);
        [$a, $b] = [$this->member(), $this->member()];
        $this->book($a, $session);
        $this->book($b, $session);

        $this->actingAs($this->admin())->patch(route('admin.sessions.cancel', $session), ['reason' => 'Trainer is ill'])->assertSessionHas('success');

        $this->assertTrue($session->fresh()->isCancelled());
        $this->assertSame(0, ClassBooking::live()->count());
        Notification::assertSentTo([$a, $b], ClassSessionCancelledNotification::class);

        $this->expectExceptionMessage('cancelled');
        $this->book($this->member(), $session);
    }

    public function test_capacity_cannot_drop_below_the_places_taken_and_raising_it_pulls_from_the_waitlist(): void
    {
        Notification::fake();
        $session = $this->makeSession(capacity: 2);
        [$a, $b, $c] = [$this->member(), $this->member(), $this->member()];
        $this->book($a, $session);
        $this->book($b, $session);
        $this->book($c, $session); // waitlisted

        $this->actingAs($this->admin());
        $this->patch(route('admin.sessions.capacity', $session), ['capacity' => 1])->assertSessionHasErrors('capacity');
        $this->assertNull($session->fresh()->capacity);

        $this->patch(route('admin.sessions.capacity', $session), ['capacity' => 3])->assertSessionHas('success');
        $this->assertSame(ClassBooking::BOOKED, ClassBooking::where('customer_id', $c->id)->first()->status);
        Notification::assertSentTo($c, ClassBookingPromotedNotification::class);
    }

    // ---- who came ---------------------------------------------------------

    public function test_attendance_is_marked_from_an_hour_before_and_logs_the_visit(): void
    {
        $session = $this->makeSession(start: '2026-10-19 18:00');
        $member = $this->member();
        $booking = $this->book($member, $session);
        $staff = $this->admin();

        try {
            $this->service()->markAttended($booking, $staff);
            $this->fail('too early');
        } catch (\App\Exceptions\ClassBookingException $e) {
            $this->assertStringContainsString('one hour before', $e->getMessage());
        }

        Carbon::setTestNow(Carbon::parse('2026-10-19 17:30', config('app.timezone')));

        $this->actingAs($staff)->patch(route('admin.bookings.attended', $booking))->assertSessionHas('success');

        $this->assertSame(ClassBooking::ATTENDED, $booking->fresh()->status);
        $this->assertSame(1, Attendance::where('customer_id', $member->id)->count());

        // Marking again, or switching to no-show, does not create a second visit.
        $this->patch(route('admin.bookings.no-show', $booking))->assertSessionHas('success');
        $this->assertSame(ClassBooking::NO_SHOW, $booking->fresh()->status);
        $this->patch(route('admin.bookings.attended', $booking));
        $this->assertSame(1, Attendance::where('customer_id', $member->id)->count());
    }

    public function test_a_waitlisted_member_cannot_be_marked_as_attended(): void
    {
        $session = $this->makeSession(capacity: 1, start: '2026-10-19 10:30');
        $this->book($this->member(), $session);
        $waiting = $this->book($this->member(), $session);

        $this->actingAs($this->admin())->patch(route('admin.bookings.attended', $waiting))->assertSessionHas('error');
        $this->assertSame(ClassBooking::WAITLISTED, $waiting->fresh()->status);
    }

    // ---- reminders --------------------------------------------------------

    public function test_reminders_go_out_once_to_booked_members_of_sessions_starting_soon(): void
    {
        Notification::fake();
        $soon = $this->makeSession(capacity: 1, start: '2026-10-19 11:30'); // 90 minutes away
        $later = $this->makeSession(start: '2026-10-19 18:00');
        $member = $this->member();
        $waiting = $this->member();
        $other = $this->member();

        $this->book($member, $soon);
        $this->book($waiting, $soon); // waitlisted: no reminder
        $this->book($other, $later);  // too far away

        $this->artisan('gym:send-class-reminders')->assertSuccessful();
        $this->artisan('gym:send-class-reminders')->assertSuccessful();

        Notification::assertSentToTimes($member, ClassReminderNotification::class, 1);
        Notification::assertNotSentTo($waiting, ClassReminderNotification::class);
        Notification::assertNotSentTo($other, ClassReminderNotification::class);
    }

    public function test_no_reminder_is_sent_for_a_cancelled_session(): void
    {
        Notification::fake();
        $session = $this->makeSession(start: '2026-10-19 11:30');
        $member = $this->member();
        $this->book($member, $session);
        $session->update(['cancelled_at' => now()]);

        $this->artisan('gym:send-class-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }
}
