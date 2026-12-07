<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\FeedbackTicket;
use App\Models\GymClass;
use App\Models\MemberNotice;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipRequest;
use App\Models\Penalty;
use App\Models\User;
use App\Notifications\ClassReminderNotification;
use App\Notifications\ClassSessionCancelledNotification;
use App\Notifications\DataErasedNotification;
use App\Notifications\FeedbackUpdatedNotification;
use App\Notifications\KycDecisionNotification;
use App\Notifications\MembershipRequestDecidedNotification;
use App\Notifications\PenaltyIssuedNotification;
use App\Services\AccountEraser;
use App\Services\DataExport;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The member's in-app notifications (C13, web part): what the app emails about is kept for them to read too.
 * Notifications are really sent here (the test mailer only collects them), not faked.
 */
class MemberNoticeTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00', config('app.timezone')));
        config(['gym.reminders.days_before' => [7, 3, 1]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function membership(User $member, string $ends): Membership
    {
        $plan = MembershipPlan::where('name', 'Monthly')->first() ?? MembershipPlan::factory()->create(['name' => 'Monthly', 'duration_days' => 90]);

        return Membership::create(['customer_id' => $member->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-01', 'ends_on' => $ends, 'amount_paid' => 1000, 'payment_method' => 'cash']);
    }

    private function booking(User $member, string $startsAt = '2026-12-01 09:00'): ClassBooking
    {
        $class = GymClass::create(['name' => 'Spin', 'capacity' => 10, 'duration_minutes' => 45, 'is_active' => true]);
        $session = ClassSession::create(['gym_class_id' => $class->id, 'starts_at' => $startsAt, 'ends_at' => Carbon::parse($startsAt)->addMinutes(45)]);

        return ClassBooking::create(['class_session_id' => $session->id, 'customer_id' => $member->id, 'status' => ClassBooking::BOOKED, 'queued_at' => now()]);
    }

    private function breakTheMail(): void
    {
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('the mail server is down'));
    }

    private function notices(User $member)
    {
        return MemberNotice::where('user_id', $member->id)->orderBy('id')->get();
    }

    private function notice(User $member, array $o = []): MemberNotice
    {
        return MemberNotice::create($o + ['user_id' => $member->id, 'key' => 'k'.MemberNotice::count(), 'title' => 'Hello', 'body' => 'World', 'url' => '/my-classes', 'notified_at' => now()]);
    }

    // ---- what arrives ------------------------------------------------------------------------------------

    public function test_the_expiry_reminder_job_also_leaves_a_notice(): void
    {
        $me = $this->customer();
        $this->membership($me, '2026-12-08');

        $this->artisan('gym:send-expiry-reminders')->assertSuccessful();

        $notice = $this->notices($me)->sole();
        $this->assertSame('Your membership ends on 08 Dec 2026', $notice->title);
        $this->assertSame('/my-membership', $notice->url);
        $this->assertNull($notice->read_at);

        $this->artisan('gym:send-expiry-reminders');
        $this->assertCount(1, $this->notices($me));
    }

    public function test_later_reminders_update_the_one_notice_instead_of_piling_up(): void
    {
        $me = $this->customer();
        $this->membership($me, '2026-12-08');
        $this->artisan('gym:send-expiry-reminders');
        MemberNotice::query()->update(['read_at' => now()]);

        Carbon::setTestNow(Carbon::parse('2026-12-05 08:00', config('app.timezone')));
        $this->artisan('gym:send-expiry-reminders');

        $this->assertCount(1, $this->notices($me));
    }

    public function test_a_class_reminder_is_saved_even_when_the_email_fails_and_a_retry_adds_nothing(): void
    {
        $me = $this->customer();
        $booking = $this->booking($me);
        $this->breakTheMail();

        $this->artisan('gym:send-class-reminders')->assertFailed();

        $notice = $this->notices($me)->sole();
        $this->assertSame('Reminder: Spin at 09:00', $notice->title);
        $this->assertNull($booking->fresh()->reminder_sent_at, 'the email is still to be retried');
        $notice->update(['read_at' => now()]);

        Carbon::setTestNow(now()->addMinutes(15));
        $this->artisan('gym:send-class-reminders');

        $this->assertCount(1, $this->notices($me));
        $this->assertNotNull($notice->fresh()->read_at, 'a retry of the same words stays read');
    }

    public function test_new_words_about_the_same_thing_make_it_unread_and_move_it_up(): void
    {
        $me = $this->customer();
        $this->membership($me, '2026-12-08');
        $this->artisan('gym:send-expiry-reminders');
        $notice = $this->notices($me)->sole();
        $notice->update(['read_at' => now(), 'body' => 'older words']);
        Carbon::setTestNow(Carbon::parse('2026-12-05 08:00', config('app.timezone')));

        $this->artisan('gym:send-expiry-reminders');

        $notice->refresh();
        $this->assertNull($notice->read_at);
        $this->assertSame('2026-12-05 08:00', $notice->notified_at->format('Y-m-d H:i'));
    }

    public function test_a_cancelled_class_leaves_a_notice(): void
    {
        $me = $this->customer();
        $session = $this->booking($me, '2026-12-03 18:00')->session;

        $me->notify(new ClassSessionCancelledNotification($session, 'Instructor is ill'));

        $notice = $this->notices($me)->sole();
        $this->assertSame('Spin is cancelled', $notice->title);
        $this->assertStringContainsString('Instructor is ill', $notice->body);
    }

    public function test_private_text_is_never_copied_into_a_notice(): void
    {
        $me = $this->customer();
        $penalty = Penalty::create(['customer_id' => $me->id, 'rule_title' => 'Secret rule', 'reason' => 'Very private reason', 'amount' => 500, 'status' => 'issued']);
        $ticket = FeedbackTicket::create(['customer_id' => $me->id, 'kind' => 'complaint', 'subject' => 'Private subject', 'body' => 'Private body']);
        $ask = MembershipRequest::create(['customer_id' => $me->id, 'type' => 'cancel', 'reason' => 'Private health reason', 'staff_note' => 'Private staff note', 'status' => 'declined']);

        $me->notify(new PenaltyIssuedNotification($penalty));
        $me->notify(new FeedbackUpdatedNotification($ticket, 'reply'));
        $me->notify(new MembershipRequestDecidedNotification($ask));
        $me->notify(new KycDecisionNotification('rejected', 'Private rejection reason'));

        $all = $this->notices($me);
        $this->assertCount(4, $all);
        $text = $all->map(fn ($n) => $n->title.' '.$n->body)->implode(' ');

        foreach (['Very private reason', 'Secret rule', 'Private subject', 'Private body', 'Private health reason', 'Private staff note', 'Private rejection reason'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }

        $this->assertSame(['/my-rules', "/my-feedback/{$ticket->id}", '/my-membership/requests', '/approval'], $all->pluck('url')->all());
    }

    public function test_each_reply_to_feedback_is_a_new_notice(): void
    {
        $me = $this->customer();
        $ticket = FeedbackTicket::create(['customer_id' => $me->id, 'kind' => 'feedback', 'subject' => 'S', 'body' => 'B']);

        $ticket->replies()->create(['from_staff' => true, 'body' => 'one']);
        $me->notify(new FeedbackUpdatedNotification($ticket, 'reply'));
        $ticket->replies()->create(['from_staff' => true, 'body' => 'two']);
        $me->notify(new FeedbackUpdatedNotification($ticket, 'reply'));
        $me->notify(new FeedbackUpdatedNotification($ticket, 'resolved'));

        $this->assertSame(['The gym replied to you', 'The gym replied to you', 'Your feedback was resolved'], $this->notices($me)->pluck('title')->all());
    }

    public function test_every_member_notification_has_a_complete_in_app_copy(): void
    {
        $classes = collect(glob(app_path('Notifications/*.php')))->map(fn ($f) => 'App\\Notifications\\'.basename($f, '.php'));
        // Messages already have their own inbox; an erased account has none; the weekly report goes to staff.
        $without = [\App\Notifications\ClientMessageNotification::class, DataErasedNotification::class, \App\Notifications\WeeklyReportNotification::class];

        foreach ($classes as $class) {
            $this->assertSame(
                ! in_array($class, $without, true),
                is_subclass_of($class, \App\Notifications\Contracts\InboxNotice::class),
                $class.': a new member notification needs an in-app copy, or a reason to be on the list above'
            );
        }
    }

    public function test_a_problem_with_the_inbox_never_stops_the_email(): void
    {
        $me = $this->customer();
        $booking = $this->booking($me);
        Schema::drop('member_notices');
        $sent = 0;
        Event::listen(MessageSending::class, function () use (&$sent) {
            $sent++;
        });

        $me->notify(new ClassReminderNotification($booking->load('session.gymClass')));

        $this->assertSame(1, $sent);
    }

    // ---- reading them --------------------------------------------------------------------------------------

    public function test_the_page_lists_my_notices_newest_first_and_marks_them_read(): void
    {
        $me = $this->customer();
        $this->notice($me, ['title' => 'Older one', 'notified_at' => now()->subDay()]);
        $new = $this->notice($me, ['title' => 'Newer one']);
        $this->notice($this->customer(), ['title' => 'Someone else']);

        $this->actingAs($me)->get(route('my-notices'))
            ->assertOk()->assertSeeInOrder(['Newer one', 'Older one'])->assertDontSee('Someone else')->assertSee('>New<', false)
            ->assertSee(url('/my-classes'), false);

        $this->assertNotNull($new->fresh()->read_at);
        $this->assertSame(1, MemberNotice::unread()->count(), 'the other member\'s stays unread');
        $this->actingAs($me)->get(route('my-notices'))->assertDontSee('>New<', false);
    }

    public function test_the_bell_and_the_menu_count_what_is_new(): void
    {
        $me = $this->customer();
        $this->actingAs($me)->get(route('dashboard'))->assertSee('aria-label="Notifications"', false);

        $this->notice($me);
        $this->notice($me);

        $this->actingAs($me)->get(route('dashboard'))->assertSee('aria-label="Notifications, 2 new"', false);
    }

    public function test_staff_have_no_bell_and_no_page(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);

        $this->actingAs($trainer)->get(route('dashboard'))->assertDontSee('aria-label="Notifications', false);
        $this->actingAs($trainer)->get(route('my-notices'))->assertForbidden();
    }

    public function test_it_stays_open_to_an_expired_member_and_one_waiting_for_approval(): void
    {
        $expired = $this->customer();
        $this->membership($expired, '2026-11-01');
        $this->actingAs($expired)->get(route('my-notices'))->assertOk();

        $waiting = $this->customer();
        $waiting->forceFill(['kyc_status' => 'rejected'])->saveQuietly();
        $this->actingAs($waiting)->get(route('my-notices'))->assertOk();
    }

    public function test_the_permission_controls_the_page_and_the_bell(): void
    {
        $me = $this->customer();
        Role::findByName(RoleName::Customer->value)->revokePermissionTo('my_notices.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($me->fresh())->get(route('my-notices'))->assertForbidden();
        $this->actingAs($me->fresh())->get(route('dashboard'))->assertDontSee('aria-label="Notifications', false);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('my-notices'))->assertRedirect(route('login'));
    }

    // ---- privacy -------------------------------------------------------------------------------------------

    public function test_notices_are_in_my_download_and_go_when_my_account_is_erased(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $this->notice($me, ['title' => 'Mine to download']);
        $this->notice($other);

        $this->assertSame('Mine to download', app(DataExport::class)->data($me)['notifications'][0]['title']);

        Notification::fake();
        app(AccountEraser::class)->erase($me, $this->admin());

        $this->assertSame(0, $this->notices($me)->count());
        $this->assertSame(1, $this->notices($other)->count());
    }
}
