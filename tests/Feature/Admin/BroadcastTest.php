<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Broadcast;
use App\Models\ClientMessage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\ClientMessageNotification;
use App\Services\BroadcastService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

/** Announcements to many members: audiences, sending now or later, delivery and read numbers, templates (A14). */
class BroadcastTest extends RbacTestCase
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

    private function member(string $name, ?string $start = null, ?string $end = null, array $attributes = []): User
    {
        $member = $this->customer($attributes + ['name' => $name]);

        if ($start) {
            Membership::create([
                'customer_id' => $member->id,
                'plan_id' => MembershipPlan::factory()->create(['name' => 'Plan '.MembershipPlan::count(), 'duration_days' => 30])->id,
                'starts_on' => $start, 'ends_on' => $end, 'amount_paid' => 1000, 'payment_method' => 'cash',
            ]);
        }

        return $member;
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Gym closed on Sunday',
            'body' => 'Hi {name}, we are closed this Sunday for cleaning.',
            'audience' => 'all',
            'send_email' => '1',
        ], $overrides);
    }

    private function announce(User $by, array $overrides = [])
    {
        return $this->actingAs($by)->post(route('admin.broadcasts.store'), $this->form($overrides));
    }

    private function names(string $audience, ?int $trainerId = null): array
    {
        return app(BroadcastService::class)->audience($audience, $trainerId)->orderBy('name')->pluck('name')->all();
    }

    // ---- audiences ---------------------------------------------------------------------------------

    public function test_every_member_means_active_approved_customers_only(): void
    {
        $this->member('Anna Active');
        $this->member('Blocked Bo', null, null, ['is_active' => false]);
        $this->member('Waiting Wes', null, null, ['kyc_status' => 'pending']);
        $this->member('Deleted Dee')->delete();
        $this->admin()->update(['name' => 'Staff Sam']);
        $this->userWithRole(RoleName::Trainer, ['name' => 'Trainer Tia']);

        $this->assertSame(['Anna Active'], $this->names('all'));
    }

    public function test_the_membership_audiences(): void
    {
        $this->member('Running Rob', '2026-11-01', '2026-12-20');
        $this->member('Ending Eve', '2026-10-25', '2026-11-24');
        $this->member('Lapsed Lia', '2026-09-01', '2026-10-01');
        $this->member('Never Nia');

        $this->assertSame(['Ending Eve', 'Running Rob'], $this->names('active_membership'));
        $this->assertSame(['Ending Eve'], $this->names('expiring'));
        $this->assertSame(['Lapsed Lia'], $this->names('expired'));
        $this->assertSame(['Never Nia'], $this->names('no_membership'));
    }

    public function test_the_trainer_audience_is_that_trainers_clients(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $this->member('Client One', null, null, ['trainer_id' => $trainer->id]);
        $this->member('Someone Else');

        $this->assertSame(['Client One'], $this->names('trainer', $trainer->id));
        $this->assertSame([], $this->names('trainer', null));
    }

    public function test_the_form_shows_how_many_are_in_each_audience(): void
    {
        $this->member('One');
        $this->member('Two');

        $this->actingAs($this->admin())->get(route('admin.broadcasts.create'))
            ->assertOk()->assertSee('Every member (2)')->assertSee('Members who never had a membership (2)');
    }

    // ---- sending now ---------------------------------------------------------------------------------

    public function test_an_announcement_reaches_every_member_in_the_inbox_and_by_email(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $priya = $this->member('Priya Sharma');
        $omar = $this->member('Omar Khan');
        $this->member('Blocked Bo', null, null, ['is_active' => false]);

        $this->announce($admin)->assertRedirect()->assertSessionHas('success');

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('sent', $broadcast->status);
        $this->assertSame(2, $broadcast->recipients_count);
        $this->assertEquals(now(), $broadcast->sent_at);

        $this->assertSame(2, ClientMessage::where('broadcast_id', $broadcast->id)->count());
        $mine = ClientMessage::where('customer_id', $priya->id)->firstOrFail();
        $this->assertSame('Gym closed on Sunday', $mine->title);
        $this->assertSame('Hi Priya, we are closed this Sunday for cleaning.', $mine->body);
        $this->assertSame($admin->id, $mine->sender_id);
        $this->assertEquals(now(), $mine->emailed_at);

        Notification::assertSentTo([$priya, $omar], ClientMessageNotification::class);
        Notification::assertCount(2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'broadcast.sent', 'user_id' => $admin->id]);
    }

    public function test_the_email_uses_the_title_as_the_subject(): void
    {
        $member = $this->member('Priya Sharma');
        $message = ClientMessage::create(['customer_id' => $member->id, 'sender_id' => $this->admin()->id, 'title' => 'Gym closed on Sunday', 'body' => 'We are closed.']);

        $mail = (new ClientMessageNotification($message))->toMail($member);

        $this->assertSame('Gym closed on Sunday', $mail->subject);
        $this->assertContains('We are closed.', $mail->introLines);
        $this->assertNotContains('Admin sent you a message:', $mail->introLines);
    }

    public function test_inbox_only_sends_no_email(): void
    {
        Notification::fake();
        $this->member('Priya Sharma');

        $this->announce($this->admin(), ['send_email' => '0'])->assertSessionHasNoErrors();

        $this->assertSame(1, ClientMessage::count());
        $this->assertNull(ClientMessage::first()->emailed_at);
        Notification::assertNothingSent();
    }

    public function test_a_member_with_an_unverified_email_gets_the_inbox_message_only(): void
    {
        Notification::fake();
        $this->member('Verified Val');
        $unverified = $this->member('Unverified Uma', null, null, ['email_verified_at' => null]);

        $this->announce($this->admin())->assertSessionHasNoErrors();

        $this->assertSame(2, ClientMessage::count());
        Notification::assertNotSentTo($unverified, ClientMessageNotification::class);
        $this->assertNull(ClientMessage::where('customer_id', $unverified->id)->first()->emailed_at);
    }

    public function test_a_mail_problem_does_not_stop_the_announcement(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail server down'));
        $this->member('One');
        $this->member('Two');

        $this->announce($this->admin())->assertSessionHasNoErrors();

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('sent', $broadcast->status);
        $this->assertSame(2, ClientMessage::count());
        $this->assertSame(0, ClientMessage::whereNotNull('emailed_at')->count());

        $this->actingAs($this->admin())->get(route('admin.broadcasts.show', $broadcast))->assertOk()->assertSee('Not emailed');
    }

    public function test_sending_twice_never_gives_a_member_two_copies(): void
    {
        Notification::fake();
        $this->member('One');
        $broadcast = Broadcast::create([
            'created_by' => $this->admin()->id, 'title' => 'Hello', 'body' => 'Body text', 'audience' => 'all',
            'send_email' => true, 'status' => 'scheduled', 'scheduled_at' => now(),
        ]);

        app(BroadcastService::class)->send($broadcast);
        app(BroadcastService::class)->send($broadcast->fresh());
        // Even if the status were reset by mistake, the member already has it.
        $broadcast->forceFill(['status' => 'scheduled'])->save();
        app(BroadcastService::class)->send($broadcast->fresh());

        $this->assertSame(1, ClientMessage::count());
        Notification::assertCount(1);
    }

    public function test_a_failure_part_way_marks_it_failed_and_keeps_who_got_it(): void
    {
        $this->member('One');
        $this->member('Two');
        $this->member('Three');
        $count = 0;
        ClientMessage::creating(function () use (&$count) {
            if (++$count === 2) {
                throw new \RuntimeException('disk full');
            }
        });

        $this->announce($this->admin(), ['send_email' => '0'])->assertSessionHasNoErrors();

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('failed', $broadcast->status);
        $this->assertSame(1, $broadcast->recipients_count);
        $this->actingAs($this->admin())->get(route('admin.broadcasts.show', $broadcast))->assertOk()->assertSee('Sending stopped part-way');
    }

    // ---- sending later ---------------------------------------------------------------------------------

    public function test_a_scheduled_announcement_waits_until_its_time(): void
    {
        Notification::fake();
        $this->member('One');

        $this->announce($this->admin(), ['scheduled_at' => '2026-11-20T08:30'])->assertRedirect()->assertSessionHas('success', 'The announcement is scheduled.');

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('scheduled', $broadcast->status);
        $this->assertSame('2026-11-20 08:30', $broadcast->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(0, ClientMessage::count());

        $this->artisan('gym:send-due-broadcasts')->assertSuccessful();
        $this->assertSame('scheduled', $broadcast->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-11-20 08:31', config('app.timezone')));
        $this->artisan('gym:send-due-broadcasts')->assertSuccessful();

        $this->assertSame('sent', $broadcast->fresh()->status);
        $this->assertSame(1, ClientMessage::count());

        // Running it again changes nothing.
        $this->artisan('gym:send-due-broadcasts')->assertSuccessful();
        $this->assertSame(1, ClientMessage::count());
    }

    public function test_the_audience_is_worked_out_when_it_is_sent(): void
    {
        $this->member('Early Eli');
        $this->announce($this->admin(), ['scheduled_at' => '2026-11-20T08:30', 'send_email' => '0']);
        $this->member('Late Liv');

        Carbon::setTestNow(Carbon::parse('2026-11-20 09:00', config('app.timezone')));
        $this->artisan('gym:send-due-broadcasts');

        $this->assertSame(2, ClientMessage::count());
    }

    public function test_the_scheduler_runs_the_due_announcements_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('gym:send-due-broadcasts')->assertSuccessful();
    }

    public function test_a_scheduled_announcement_can_be_cancelled_once(): void
    {
        $this->member('One');
        $admin = $this->admin();
        $this->announce($admin, ['scheduled_at' => '2026-11-20T08:30']);
        $broadcast = Broadcast::firstOrFail();

        $this->actingAs($admin)->post(route('admin.broadcasts.cancel', $broadcast))->assertRedirect(route('admin.broadcasts.index'))->assertSessionHas('success');
        $this->assertSame('cancelled', $broadcast->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-11-21 09:00', config('app.timezone')));
        $this->artisan('gym:send-due-broadcasts');
        $this->assertSame(0, ClientMessage::count());

        $this->actingAs($admin)->post(route('admin.broadcasts.cancel', $broadcast))->assertSessionHas('error');
        $this->assertDatabaseHas('audit_logs', ['action' => 'broadcast.cancelled']);
    }

    public function test_one_that_was_already_sent_cannot_be_cancelled(): void
    {
        $this->member('One');
        $admin = $this->admin();
        $this->announce($admin, ['send_email' => '0']);
        $broadcast = Broadcast::firstOrFail();

        $this->actingAs($admin)->post(route('admin.broadcasts.cancel', $broadcast))->assertSessionHas('error');
        $this->assertSame('sent', $broadcast->fresh()->status);
    }

    // ---- validation ------------------------------------------------------------------------------------

    public function test_bad_input_is_refused(): void
    {
        $this->member('One');
        $admin = $this->admin();

        $this->announce($admin, ['title' => ''])->assertSessionHasErrors('title');
        $this->announce($admin, ['title' => 'ab'])->assertSessionHasErrors('title');
        $this->announce($admin, ['title' => str_repeat('x', 121)])->assertSessionHasErrors('title');
        $this->announce($admin, ['body' => ''])->assertSessionHasErrors('body');
        $this->announce($admin, ['body' => str_repeat('x', 2001)])->assertSessionHasErrors('body');
        $this->announce($admin, ['audience' => 'everyone_on_earth'])->assertSessionHasErrors('audience');
        $this->announce($admin, ['scheduled_at' => '2026-11-18T09:00'])->assertSessionHasErrors('scheduled_at');
        $this->announce($admin, ['scheduled_at' => 'next tuesday-ish'])->assertSessionHasErrors('scheduled_at');

        $this->assertSame(0, Broadcast::count());
    }

    public function test_the_trainer_audience_needs_a_real_trainer(): void
    {
        $this->member('One');
        $admin = $this->admin();

        $this->announce($admin, ['audience' => 'trainer'])->assertSessionHasErrors('trainer_id');
        $this->announce($admin, ['audience' => 'trainer', 'trainer_id' => 99999])->assertSessionHasErrors('trainer_id');
        $this->announce($admin, ['audience' => 'trainer', 'trainer_id' => $this->customer()->id])->assertSessionHasErrors('trainer_id');
        $this->assertSame(0, Broadcast::count());
    }

    public function test_an_empty_audience_is_refused(): void
    {
        $this->announce($this->admin(), ['audience' => 'expired'])->assertSessionHasErrors('audience');

        $this->assertSame(0, Broadcast::count());
    }

    public function test_sending_to_one_trainers_clients(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $mine = $this->member('My Client', null, null, ['trainer_id' => $trainer->id]);
        $this->member('Not Mine');

        $this->announce($this->admin(), ['audience' => 'trainer', 'trainer_id' => $trainer->id, 'send_email' => '0'])->assertSessionHasNoErrors();

        $this->assertSame([$mine->id], ClientMessage::pluck('customer_id')->all());
        $this->assertSame($trainer->id, Broadcast::first()->trainer_id);
    }

    // ---- templates -----------------------------------------------------------------------------------------

    public function test_a_text_can_be_saved_as_a_template_and_deleted(): void
    {
        $this->member('One');
        $admin = $this->admin();

        $this->announce($admin, ['template_name' => 'Closed day', 'send_email' => '0'])->assertSessionHasNoErrors();

        $template = NotificationTemplate::firstOrFail();
        $this->assertSame('Closed day', $template->name);
        $this->assertSame('Gym closed on Sunday', $template->title);

        $this->actingAs($admin)->get(route('admin.broadcasts.create'))->assertOk()->assertSee('Closed day')->assertSee('Saved texts');

        $this->actingAs($admin)->delete(route('admin.notification-templates.destroy', $template))->assertRedirect();
        $this->assertSame(0, NotificationTemplate::count());
    }

    // ---- reports ----------------------------------------------------------------------------------------------

    public function test_the_list_and_detail_show_reached_emailed_and_read(): void
    {
        $admin = $this->admin();
        $reader = $this->member('Reader Rae');
        $this->member('Skipper Sid');
        $this->announce($admin)->assertSessionHasNoErrors();
        $broadcast = Broadcast::firstOrFail();

        $this->actingAs($reader)->get(route('my-messages'))->assertOk();

        $this->actingAs($admin)->get(route('admin.broadcasts.index'))
            ->assertOk()->assertSee('Gym closed on Sunday')->assertSee('50%');

        $this->actingAs($admin)->get(route('admin.broadcasts.show', $broadcast))
            ->assertOk()
            ->assertSee('Reader Rae')->assertSee('Skipper Sid')
            ->assertSeeInOrder(['Reader Rae', 'Read ', 'Skipper Sid', 'Not read yet'])
            ->assertSee('Hi {name}, we are closed this Sunday for cleaning.');

        $this->assertSame(2, Broadcast::withDeliveryCounts()->first()->emailed_count);
        $this->assertSame(1, Broadcast::withDeliveryCounts()->first()->read_count);
    }

    // ---- the member's inbox -----------------------------------------------------------------------------------

    public function test_the_member_reads_the_announcement_in_my_messages(): void
    {
        $member = $this->member('Priya Sharma');
        $this->announce($this->admin())->assertSessionHasNoErrors();

        $this->actingAs($member)->get(route('my-fitness'))->assertSee('bg-indigo-500/30', false);
        $this->actingAs($member)->get(route('my-messages'))
            ->assertOk()->assertSee('Announcement')->assertSee('Gym closed on Sunday')->assertSee('Hi Priya, we are closed this Sunday for cleaning.');
    }

    public function test_a_trainers_client_page_does_not_list_gym_wide_announcements(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->member('Priya Sharma', null, null, ['trainer_id' => $trainer->id]);
        $this->announce($this->admin(), ['send_email' => '0']);

        $this->actingAs($trainer)->get(route('admin.schedules.messages.index', $client))
            ->assertOk()->assertDontSee('Gym closed on Sunday')->assertSee('Nothing sent');
    }

    // ---- who may use it -------------------------------------------------------------------------------------------

    public function test_trainers_and_customers_cannot_use_announcements_by_default(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $broadcast = Broadcast::create(['created_by' => null, 'title' => 'Hello', 'body' => 'Body', 'audience' => 'all', 'status' => 'sent', 'scheduled_at' => now()]);

        foreach ([$trainer, $this->customer()] as $user) {
            $this->actingAs($user)->get(route('admin.broadcasts.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.broadcasts.create'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.broadcasts.show', $broadcast))->assertForbidden();
            $this->actingAs($user)->post(route('admin.broadcasts.store'), $this->form())->assertForbidden();
            $this->actingAs($user)->post(route('admin.broadcasts.cancel', $broadcast))->assertForbidden();
        }

        $this->assertSame(1, Broadcast::count());
    }

    public function test_a_viewer_can_read_the_reports_but_not_send(): void
    {
        $viewer = $this->userWithRole(RoleName::Trainer);
        $viewer->givePermissionTo('broadcasts.view');
        $broadcast = Broadcast::create(['created_by' => null, 'title' => 'Hello there', 'body' => 'Body', 'audience' => 'all', 'status' => 'scheduled', 'scheduled_at' => now()->addDay()]);

        $this->actingAs($viewer)->get(route('admin.broadcasts.index'))->assertOk()->assertSee('Hello there')->assertDontSee('New announcement');
        $this->actingAs($viewer)->get(route('admin.broadcasts.show', $broadcast))->assertOk()->assertDontSee('Cancel announcement');
        $this->actingAs($viewer)->get(route('admin.broadcasts.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.broadcasts.cancel', $broadcast))->assertForbidden();
    }

    public function test_the_seeder_gives_admins_the_announcement_permissions(): void
    {
        $admin = $this->admin();

        $this->assertTrue($admin->can('broadcasts.view'));
        $this->assertTrue($admin->can('broadcasts.create'));
        $this->assertFalse($this->userWithRole(RoleName::Trainer)->can('broadcasts.create'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('admin.broadcasts.index'))->assertRedirect(route('login'));
        $this->post(route('admin.broadcasts.store'), $this->form())->assertRedirect(route('login'));
    }

    public function test_the_menu_has_an_announcements_link_for_staff_who_may_see_it(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertSee(route('admin.broadcasts.index'), false);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertOk()->assertDontSee(route('admin.broadcasts.index'), false);
    }
}
