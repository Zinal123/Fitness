<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClientMessage;
use App\Models\User;
use App\Notifications\ClientMessageNotification;
use App\Services\GlobalControls;
use App\Services\GymSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/** Global controls: block all members, sign everybody out, maintenance mode, emergency notice (A16). */
class GlobalControlsTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function controls(): GlobalControls
    {
        return app(GlobalControls::class);
    }

    // ---- the page and who may use it ------------------------------------------------------------------------

    public function test_an_admin_sees_the_page_and_the_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.controls.show'))->assertOk()
            ->assertSee('Block all members')->assertSee('Members can use the app')->assertSee('Maintenance mode')->assertSee('Emergency notice');
    }

    public function test_the_default_permissions_and_the_menu_link(): void
    {
        $this->assertTrue($this->admin()->can('controls.view'));
        $this->assertTrue($this->admin()->can('controls.edit'));
        $this->assertFalse($this->userWithRole(RoleName::Trainer)->can('controls.view'));
        $this->assertFalse($this->customer()->can('controls.view'));

        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertSee(route('admin.controls.show'), false);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertDontSee(route('admin.controls.show'), false);
    }

    public function test_nobody_else_can_use_the_controls(): void
    {
        $viewer = $this->userWithRole(RoleName::Trainer);
        $viewer->givePermissionTo('controls.view');
        $member = $this->customer();

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('admin.controls.show'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.controls.members'), ['enabled' => 1])->assertForbidden();
            $this->actingAs($user)->post(route('admin.controls.logout'), ['scope' => 'members'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.controls.maintenance'), ['enabled' => 1])->assertForbidden();
            $this->actingAs($user)->post(route('admin.controls.notice'), ['notice' => 'Hello there'])->assertForbidden();
        }

        // someone who may only look can look, and nothing more
        $this->actingAs($viewer)->get(route('admin.controls.show'))->assertOk()->assertDontSee('Block all members</button>', false);
        $this->actingAs($viewer)->post(route('admin.controls.members'), ['enabled' => 1])->assertForbidden();

        $this->assertFalse($this->controls()->membersBlocked());
        $this->assertFalse($this->controls()->maintenance());
        $this->assertNull($this->controls()->notice());
        $this->assertNull($member->fresh()->sessions_revoked_at);
    }

    // ---- block all members -------------------------------------------------------------------------------------

    public function test_blocking_members_sends_them_to_the_closed_page_but_not_staff(): void
    {
        $this->actingAs($this->admin())->post(route('admin.controls.members'), ['enabled' => 1, 'message' => 'Closed for a power cut.'])->assertSessionHasNoErrors();

        $this->assertTrue($this->controls()->membersBlocked());

        $member = $this->customer();
        $this->actingAs($member)->get(route('dashboard'))->assertRedirect(route('members.closed'));
        $this->actingAs($member)->get(route('my-schedule'))->assertRedirect(route('members.closed'));
        $this->actingAs($member)->get(route('my-messages'))->assertRedirect(route('members.closed'));
        $this->actingAs($member)->get(route('members.closed'))->assertOk()->assertSee('Closed for a power cut.')->assertSee('Sign out');
        $this->actingAs($member)->getJson(route('my-schedule'))->assertStatus(423);

        $this->actingAs($this->admin())->get(route('admin.attendance.index'))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertOk();
        $this->assertNotNull(AuditLog::where('action', 'controls.members_blocked')->first());
    }

    public function test_a_blocked_member_can_still_sign_out(): void
    {
        $this->controls()->blockMembers(true, null, $this->admin());

        $this->actingAs($this->customer())->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_the_default_message_is_used_and_unblocking_lets_them_back_in(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.controls.members'), ['enabled' => 1, 'message' => '  '])->assertSessionHasNoErrors();

        $member = $this->customer();
        $this->actingAs($member)->get(route('members.closed'))->assertOk()->assertSee('closed for members right now');

        $this->actingAs($admin)->post(route('admin.controls.members'), ['enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('dashboard'))->assertOk();
        $this->assertNull(app(GymSettings::class)->get('controls.members_message'));
        $this->assertNotNull(AuditLog::where('action', 'controls.members_unblocked')->first());
    }

    public function test_the_closed_page_is_not_open_to_everyone(): void
    {
        $this->get(route('members.closed'))->assertRedirect(route('login'));
    }

    public function test_the_block_message_is_validated(): void
    {
        $this->actingAs($this->admin())->post(route('admin.controls.members'), ['enabled' => 1, 'message' => str_repeat('x', 301)])->assertSessionHasErrors('message');
        $this->actingAs($this->admin())->post(route('admin.controls.members'), [])->assertSessionHasErrors('enabled');

        $this->assertFalse($this->controls()->membersBlocked());
    }

    // ---- sign everybody out ---------------------------------------------------------------------------------------

    public function test_signing_all_members_out_leaves_staff_alone(): void
    {
        $admin = $this->admin();
        $trainer = $this->userWithRole(RoleName::Trainer);
        $member = $this->customer(['remember_token' => 'abc']);
        $other = $this->customer();

        $this->actingAs($admin)->post(route('admin.controls.logout'), ['scope' => 'members'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertNotNull($member->fresh()->sessions_revoked_at);
        $this->assertNotNull($other->fresh()->sessions_revoked_at);
        $this->assertNull($member->fresh()->remember_token);
        $this->assertNull($trainer->fresh()->sessions_revoked_at);
        $this->assertNull($admin->fresh()->sessions_revoked_at);
        $this->assertNotNull(AuditLog::where('action', 'controls.force_logout')->first());
    }

    public function test_a_member_with_an_older_session_is_signed_out_at_the_next_request(): void
    {
        $member = $this->customer();
        $this->actingAs($member)->withSession([EnsureUserIsActive::SIGNED_IN_AT => now()->subHour()->timestamp])->get(route('dashboard'))->assertOk();

        $this->actingAs($this->admin())->post(route('admin.controls.logout'), ['scope' => 'members']);

        $this->actingAs($member->fresh())->withSession([EnsureUserIsActive::SIGNED_IN_AT => now()->subHour()->timestamp])->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_signing_everyone_out_keeps_the_person_who_did_it_signed_in(): void
    {
        $admin = $this->admin();
        $trainer = $this->userWithRole(RoleName::Trainer);
        $this->customer();

        $this->actingAs($admin)->post(route('admin.controls.logout'), ['scope' => 'everyone'])->assertSessionHasNoErrors();

        $this->assertNotNull($trainer->fresh()->sessions_revoked_at);
        $this->actingAs($admin->fresh())->get(route('admin.controls.show'))->assertOk();
        $this->assertAuthenticatedAs($admin);
        $this->assertSame(now()->timestamp, session(EnsureUserIsActive::SIGNED_IN_AT));
    }

    public function test_the_scope_is_validated(): void
    {
        $this->actingAs($this->admin())->post(route('admin.controls.logout'), ['scope' => 'robots'])->assertSessionHasErrors('scope');
        $this->actingAs($this->admin())->post(route('admin.controls.logout'), [])->assertSessionHasErrors('scope');
    }

    // ---- maintenance mode -------------------------------------------------------------------------------------------

    public function test_maintenance_shows_everyone_the_page_except_those_who_manage_the_controls(): void
    {
        $this->actingAs($this->admin())->post(route('admin.controls.maintenance'), ['enabled' => 1, 'message' => 'Upgrading the servers.'])->assertSessionHasNoErrors();

        $this->assertTrue($this->controls()->maintenance());

        $this->actingAs($this->customer())->get(route('dashboard'))->assertStatus(503)->assertSee('Upgrading the servers.')->assertSee('back soon');
        $this->actingAs($this->customer())->get(route('dashboard'))->assertHeader('Retry-After', 300);
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertStatus(503);
        $this->actingAs($this->customer())->getJson(route('dashboard'))->assertStatus(503)->assertJson(['message' => 'Upgrading the servers.']);

        // the people who may switch it off can still get in
        $this->actingAs($this->admin())->get(route('admin.controls.show'))->assertOk()->assertSee('Switch maintenance mode off');
        $this->assertNotNull(AuditLog::where('action', 'controls.maintenance_on')->first());
    }

    public function test_maintenance_keeps_the_sign_in_the_health_check_and_the_webhook_open(): void
    {
        $this->controls()->setMaintenance(true, null, $this->admin());

        auth()->logout();
        $this->get(route('login'))->assertOk();
        $this->get(route('health'))->assertOk();
        $this->get('/')->assertStatus(503);
        // the webhook answers (a bad signature is its own error, not a maintenance page)
        $this->assertNotSame(503, $this->postJson(route('webhooks.razorpay'), [])->getStatusCode());
    }

    public function test_an_admin_can_sign_in_during_maintenance_and_then_switch_it_off(): void
    {
        $admin = $this->userWithRole(RoleName::Admin, ['password' => bcrypt('secret-pass-123')]);
        $this->controls()->setMaintenance(true, null, $admin);
        auth()->logout();

        $this->post(route('login'), ['email' => $admin->email, 'password' => 'secret-pass-123'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);

        $this->post(route('admin.controls.maintenance'), ['enabled' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->controls()->maintenance());
        $this->actingAs($this->customer())->get(route('dashboard'))->assertOk();
    }

    public function test_the_maintenance_default_message(): void
    {
        $this->controls()->setMaintenance(true, '', $this->admin());

        $this->actingAs($this->customer())->get(route('dashboard'))->assertStatus(503)->assertSee('making some improvements');
    }

    // ---- the emergency notice ------------------------------------------------------------------------------------------

    public function test_a_posted_notice_shows_on_every_page_until_it_is_taken_down(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => 'Fire drill at 5 pm, please leave calmly.'])->assertSessionHasNoErrors();

        $this->assertSame('Fire drill at 5 pm, please leave calmly.', $this->controls()->notice());

        $this->actingAs($this->customer())->get(route('dashboard'))->assertSee('Fire drill at 5 pm');
        $this->actingAs($admin)->get(route('admin.attendance.index'))->assertSee('Fire drill at 5 pm');
        auth()->logout();
        $this->get(route('login'))->assertSee('Fire drill at 5 pm');

        $this->actingAs($admin)->delete(route('admin.controls.notice.clear'))->assertSessionHasNoErrors();
        $this->assertNull($this->controls()->notice());
        $this->actingAs($this->customer())->get(route('dashboard'))->assertDontSee('Fire drill');
        $this->assertNotNull(AuditLog::where('action', 'controls.notice_cleared')->first());
    }

    public function test_the_notice_is_escaped_and_validated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => '<script>alert(1)</script>'])->assertSessionHasNoErrors();
        $this->actingAs($this->customer())->get(route('dashboard'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => ''])->assertSessionHasErrors('notice');
        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => str_repeat('x', 301)])->assertSessionHasErrors('notice');
        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => 'ab'])->assertSessionHasErrors('notice');
    }

    public function test_the_notice_can_also_go_to_every_member_as_an_announcement(): void
    {
        Notification::fake();
        $a = $this->customer();
        $b = $this->customer();
        $this->customer(['is_active' => false]);

        $this->actingAs($this->admin())->post(route('admin.controls.notice'), ['notice' => 'The gym is closed today.', 'announce' => '1'])->assertSessionHasNoErrors();

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('all', $broadcast->audience);
        $this->assertTrue($broadcast->send_email);
        $this->assertSame(2, ClientMessage::where('broadcast_id', $broadcast->id)->count());
        Notification::assertSentTo([$a, $b], ClientMessageNotification::class);

        // without the box nothing is sent
        $this->actingAs($this->admin())->post(route('admin.controls.notice'), ['notice' => 'Another notice here.'])->assertSessionHasNoErrors();
        $this->assertSame(1, Broadcast::count());
    }

    // ---- the pieces work together -----------------------------------------------------------------------------------

    public function test_the_state_survives_between_requests_and_is_audited(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.controls.members'), ['enabled' => 1]);
        $this->actingAs($admin)->post(route('admin.controls.maintenance'), ['enabled' => 1]);
        $this->actingAs($admin)->post(route('admin.controls.notice'), ['notice' => 'Be careful today.']);

        $this->actingAs($admin)->get(route('admin.controls.show'))->assertOk()
            ->assertSee('Members are blocked')->assertSee('Switch maintenance mode off')->assertSee('Take the notice down')->assertSee('Be careful today.');

        $this->assertSame(3, AuditLog::where('action', 'like', 'controls.%')->count());
    }
}
