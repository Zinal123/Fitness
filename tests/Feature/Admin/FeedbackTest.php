<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\FeedbackUpdatedNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Feedback and complaints: the member sends and follows them, staff answer and set the status (A13, C12). */
class FeedbackTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function send(User $member, array $overrides = [])
    {
        return $this->actingAs($member)->post(route('my-feedback.store'), $overrides + [
            'kind' => 'complaint', 'subject' => 'Showers are cold', 'body' => 'The showers have been cold since Monday morning.',
        ]);
    }

    private function ticket(User $member, array $overrides = []): FeedbackTicket
    {
        return FeedbackTicket::create($overrides + [
            'customer_id' => $member->id, 'kind' => 'complaint', 'subject' => 'Showers are cold', 'body' => 'Cold since Monday.',
            'status' => 'open', 'last_reply_from' => 'member', 'last_reply_at' => now(),
        ]);
    }

    // ---- the member sends ---------------------------------------------------------------------------------

    public function test_a_member_sends_a_complaint_and_sees_it_in_their_list(): void
    {
        $member = $this->customer();

        $this->send($member)->assertSessionHasNoErrors();

        $ticket = FeedbackTicket::firstOrFail();
        $this->assertSame($member->id, $ticket->customer_id);
        $this->assertSame('complaint', $ticket->kind);
        $this->assertSame('open', $ticket->status);
        $this->assertSame('member', $ticket->last_reply_from);

        $this->actingAs($member)->get(route('my-feedback.index'))->assertOk()->assertSee('Showers are cold')->assertSee('Complaint');
        $this->actingAs($member)->get(route('my-feedback.show', $ticket))->assertOk()->assertSee('cold since Monday morning');
    }

    public function test_the_text_is_stored_encrypted_and_the_log_never_holds_it(): void
    {
        $this->send($this->customer(), ['subject' => 'Trainer Ravi shouted at me', 'body' => 'He shouted at me in front of everyone.'])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('Ravi', DB::table('feedback_tickets')->value('subject'));
        $this->assertStringNotContainsString('shouted', DB::table('feedback_tickets')->value('body'));

        $log = AuditLog::where('action', 'like', 'feedback.%')->get();
        $this->assertNotEmpty($log);
        $this->assertStringNotContainsString('Ravi', $log->toJson());
        $this->assertStringNotContainsString('shouted', $log->toJson());
    }

    public function test_the_form_is_validated(): void
    {
        $member = $this->customer();

        $this->send($member, ['kind' => 'rant'])->assertSessionHasErrors('kind');
        $this->send($member, ['subject' => 'ab'])->assertSessionHasErrors('subject');
        $this->send($member, ['body' => 'short'])->assertSessionHasErrors('body');
        $this->send($member, ['body' => str_repeat('x', 2001)])->assertSessionHasErrors('body');

        $this->assertSame(0, FeedbackTicket::count());
    }

    public function test_a_member_cannot_flood_the_gym_with_open_items(): void
    {
        $member = $this->customer();

        foreach (range(1, FeedbackTicket::MAX_ACTIVE_PER_MEMBER) as $i) {
            $this->ticket($member, ['subject' => "Item {$i}"]);
        }

        $this->send($member)->assertSessionHasErrors('subject');
        $this->assertSame(FeedbackTicket::MAX_ACTIVE_PER_MEMBER, FeedbackTicket::count());

        // a closed item does not count
        FeedbackTicket::first()->update(['status' => 'closed']);
        $this->send($member)->assertSessionHasNoErrors();
    }

    // ---- staff answer --------------------------------------------------------------------------------------

    public function test_staff_see_the_inbox_and_the_thread(): void
    {
        $admin = $this->admin();
        $ticket = $this->ticket($this->customer(['name' => 'Chilly Chandra']));

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk()->assertSee('Chilly Chandra')->assertSee('Showers are cold')->assertSee('Waiting for us');
        $this->actingAs($admin)->get(route('admin.feedback.show', $ticket))->assertOk()->assertSee('Cold since Monday.');
    }

    public function test_a_staff_reply_moves_it_to_in_progress_and_emails_the_member(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $member = $this->customer();
        $ticket = $this->ticket($member);

        $this->actingAs($admin)->post(route('admin.feedback.reply', $ticket), ['body' => 'We are fixing the boiler today.'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertSame('staff', $ticket->last_reply_from);
        $this->assertSame($admin->id, $ticket->handled_by);
        $this->assertFalse($ticket->awaitsStaff());
        $this->assertSame('We are fixing the boiler today.', $ticket->replies()->firstOrFail()->body);
        $this->assertTrue($ticket->replies()->firstOrFail()->from_staff);

        Notification::assertSentTo($member, FeedbackUpdatedNotification::class, fn ($n) => $n->event === 'reply');

        $this->actingAs($member)->get(route('my-feedback.show', $ticket))->assertOk()->assertSee('We are fixing the boiler today.')->assertSee($admin->name);
        $this->actingAs($member)->get(route('my-feedback.index'))->assertSee('The gym replied');
    }

    public function test_the_mail_never_contains_the_text(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member);
        $this->actingAs($this->admin())->post(route('admin.feedback.reply', $ticket), ['body' => 'Secret reply text here']);

        $mail = (new FeedbackUpdatedNotification($ticket, 'reply'))->toMail($member);

        $this->assertStringNotContainsString('Secret reply', implode(' ', array_merge($mail->introLines, $mail->outroLines)));
        $this->assertSame(route('my-feedback.show', $ticket), $mail->actionUrl);
    }

    public function test_a_mail_problem_does_not_undo_the_reply(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail server down'));
        $ticket = $this->ticket($this->customer());

        $this->actingAs($this->admin())->post(route('admin.feedback.reply', $ticket), ['body' => 'Looking into it'])->assertSessionHasNoErrors();

        $this->assertSame(1, FeedbackReply::count());
        $this->assertSame('in_progress', $ticket->fresh()->status);
    }

    public function test_the_inbox_filters_by_status_type_and_member(): void
    {
        $admin = $this->admin();
        $waiting = $this->ticket($this->customer(['name' => 'Waiting Wendy']), ['subject' => 'Waiting subject']);
        $this->ticket($this->customer(['name' => 'Answered Anil']), ['subject' => 'Answered subject', 'status' => 'in_progress', 'last_reply_from' => 'staff', 'kind' => 'feedback']);
        $this->ticket($this->customer(['name' => 'Done Dina']), ['subject' => 'Done subject', 'status' => 'resolved', 'last_reply_from' => 'staff']);

        $this->actingAs($admin)->get(route('admin.feedback.index', ['status' => 'waiting']))->assertSee('Waiting subject')->assertDontSee('Answered subject')->assertDontSee('Done subject');
        $this->actingAs($admin)->get(route('admin.feedback.index', ['status' => 'resolved']))->assertSee('Done subject')->assertDontSee('Waiting subject');
        $this->actingAs($admin)->get(route('admin.feedback.index', ['kind' => 'feedback']))->assertSee('Answered subject')->assertDontSee('Waiting subject');
        $this->actingAs($admin)->get(route('admin.feedback.index', ['search' => 'Wendy']))->assertSee('Waiting subject')->assertDontSee('Done subject');
        $this->actingAs($admin)->get(route('admin.feedback.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
        $this->assertTrue($waiting->awaitsStaff());
    }

    public function test_staff_set_the_status_and_resolving_or_closing_emails_the_member(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $member = $this->customer();
        $ticket = $this->ticket($member);

        $this->actingAs($admin)->post(route('admin.feedback.status', $ticket), ['status' => 'resolved'])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        Notification::assertSentTo($member, FeedbackUpdatedNotification::class, fn ($n) => $n->event === 'resolved');

        $this->actingAs($admin)->post(route('admin.feedback.status', $ticket), ['status' => 'closed']);
        Notification::assertSentTo($member, FeedbackUpdatedNotification::class, fn ($n) => $n->event === 'closed');

        // reopening is quiet and clears the resolved time
        $this->actingAs($admin)->post(route('admin.feedback.status', $ticket), ['status' => 'open']);
        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->resolved_at);
        Notification::assertSentToTimes($member, FeedbackUpdatedNotification::class, 2);

        $this->actingAs($admin)->post(route('admin.feedback.status', $ticket), ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_nothing_is_sent_when_the_status_does_not_change(): void
    {
        Notification::fake();
        $ticket = $this->ticket($this->customer(), ['status' => 'resolved']);

        $this->actingAs($this->admin())->post(route('admin.feedback.status', $ticket), ['status' => 'resolved']);

        Notification::assertNothingSent();
    }

    public function test_a_closed_item_takes_no_replies_from_either_side(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member, ['status' => 'closed']);

        $this->actingAs($this->admin())->post(route('admin.feedback.reply', $ticket), ['body' => 'Hello there'])->assertSessionHasErrors('body');
        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'Hello again'])->assertSessionHasErrors('body');
        $this->actingAs($member)->get(route('my-feedback.show', $ticket))->assertOk()->assertSee('This item is closed')->assertDontSee('Write back');

        $this->assertSame(0, FeedbackReply::count());
    }

    // ---- the member writes back ------------------------------------------------------------------------------

    public function test_a_member_replying_to_a_resolved_item_opens_it_again(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member, ['status' => 'resolved', 'last_reply_from' => 'staff', 'resolved_at' => now()]);

        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'Still cold this morning'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->resolved_at);
        $this->assertTrue($ticket->awaitsStaff());
        $this->assertFalse($ticket->replies()->firstOrFail()->from_staff);

        $this->actingAs($this->admin())->get(route('admin.feedback.show', $ticket))->assertSee('Still cold this morning');
    }

    public function test_a_member_reply_keeps_in_progress_and_marks_it_waiting_for_staff(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member, ['status' => 'in_progress', 'last_reply_from' => 'staff']);

        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'Thanks, any news?']);

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertTrue($ticket->awaitsStaff());
    }

    public function test_a_thread_has_a_length_limit(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member);
        $rows = array_fill(0, FeedbackTicket::MAX_REPLIES, ['ticket_id' => $ticket->id, 'user_id' => $member->id, 'from_staff' => false, 'body' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('feedback_replies')->insert($rows);

        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'One more'])->assertSessionHasErrors('body');
        $this->assertSame(FeedbackTicket::MAX_REPLIES, FeedbackReply::count());
    }

    // ---- who may do what -------------------------------------------------------------------------------------------

    public function test_a_member_only_reaches_their_own_items(): void
    {
        $other = $this->customer();
        $ticket = $this->ticket($other);
        $member = $this->customer();

        $this->actingAs($member)->get(route('my-feedback.show', $ticket))->assertNotFound();
        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'I am nosy'])->assertNotFound();
        $this->actingAs($member)->get(route('my-feedback.index'))->assertDontSee('Showers are cold');
        $this->assertSame(0, FeedbackReply::count());
    }

    public function test_members_and_trainers_cannot_use_the_staff_inbox(): void
    {
        $ticket = $this->ticket($this->customer());

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('admin.feedback.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.feedback.show', $ticket))->assertForbidden();
            $this->actingAs($user)->post(route('admin.feedback.reply', $ticket), ['body' => 'Hi there'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.feedback.status', $ticket), ['status' => 'closed'])->assertForbidden();
        }

        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_the_default_permissions(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        foreach (['feedback.view', 'feedback.reply', 'feedback.status'] as $permission) {
            $this->assertTrue($admin->can($permission), $permission);
            $this->assertFalse($customer->can($permission), $permission);
        }

        foreach (['my_feedback.view', 'my_feedback.create', 'my_feedback.reply'] as $permission) {
            $this->assertTrue($customer->can($permission), $permission);
            $this->assertFalse($admin->can($permission), $permission);
        }
    }

    public function test_the_member_permissions_are_enforced_one_by_one(): void
    {
        $member = $this->customer();
        $ticket = $this->ticket($member);
        Role::findByName('customer')->revokePermissionTo(['my_feedback.create', 'my_feedback.reply']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($member)->get(route('my-feedback.index'))->assertOk()->assertDontSee('Tell the gym');
        $this->send($member)->assertForbidden();
        $this->actingAs($member)->post(route('my-feedback.reply', $ticket), ['body' => 'Hello there'])->assertForbidden();

        $this->assertSame(1, FeedbackTicket::count());
    }

    public function test_staff_who_may_only_view_cannot_reply_or_change_the_status(): void
    {
        $ticket = $this->ticket($this->customer());
        $viewer = $this->userWithRole(RoleName::Trainer);
        $viewer->givePermissionTo('feedback.view');

        $this->actingAs($viewer)->get(route('admin.feedback.show', $ticket))->assertOk()->assertDontSee('Send reply')->assertDontSee('Set status');
        $this->actingAs($viewer)->post(route('admin.feedback.reply', $ticket), ['body' => 'Hello there'])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.feedback.status', $ticket), ['status' => 'closed'])->assertForbidden();
    }

    public function test_an_expired_member_and_one_waiting_for_approval(): void
    {
        $member = $this->customer();
        Membership::create([
            'customer_id' => $member->id,
            'plan_id' => MembershipPlan::factory()->create(['duration_days' => 30, 'grace_days' => 0])->id,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);

        $this->actingAs($member)->get(route('my-schedule'))->assertRedirect(route('my-membership'));
        $this->send($member)->assertSessionHasNoErrors();
        $this->assertSame(1, FeedbackTicket::count());

        $this->actingAs($this->customer(['kyc_status' => 'pending']))->get(route('my-feedback.index'))->assertRedirect(route('kyc.status'));
    }

    // ---- menu ---------------------------------------------------------------------------------------------------------

    public function test_the_menus_show_the_links_and_the_staff_count(): void
    {
        $this->ticket($this->customer());
        $this->ticket($this->customer(), ['status' => 'resolved', 'last_reply_from' => 'staff']);

        $this->actingAs($this->customer())->get(route('my-feedback.index'))->assertSee(route('my-feedback.index'), false);
        $this->actingAs($this->admin())->get(route('admin.feedback.index'))->assertSee(route('admin.feedback.index'), false)->assertSeeInOrder(['Feedback', '1']);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertDontSee(route('admin.feedback.index'), false);
    }

    public function test_opening_an_item_is_logged_once_without_its_text(): void
    {
        $ticket = $this->ticket($this->customer(), ['body' => 'Private words inside']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.feedback.show', $ticket));
        $this->actingAs($admin)->get(route('admin.feedback.show', $ticket));

        $this->assertSame(1, AuditLog::where('action', 'feedback.viewed')->count());
        $this->assertStringNotContainsString('Private words', AuditLog::all()->toJson());
    }
}
