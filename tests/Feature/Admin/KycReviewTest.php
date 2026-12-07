<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\KycDecisionNotification;
use App\Services\KycService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/** Sign-up approval: new members wait, staff approve or reject with a reason, the member can try again (A1 + the web side of C4). */
class KycReviewTest extends RbacTestCase
{
    /** Member pages that stay closed until the sign-up is approved. */
    private const LOCKED = ['dashboard', 'my-membership', 'my-payments', 'my-fitness', 'my-attendance', 'my-classes', 'my-videos', 'my-progress'];

    protected function setUp(): void
    {
        parent::setUp();

        // These tests are about the decision itself; the sign-up details have their own tests (KycDetailsTest).
        config(['gym.kyc.documents_required' => false]);

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function waiting(array $overrides = []): User
    {
        return $this->customer($overrides + ['kyc_status' => 'pending', 'kyc_submitted_at' => now()->subDay()]);
    }

    private function rejected(string $reason = 'The phone number does not work'): User
    {
        return $this->customer([
            'kyc_status' => 'rejected',
            'kyc_rejection_reason' => $reason,
            'kyc_reviewed_at' => now()->subHour(),
            'kyc_reviewed_by' => $this->admin()->id,
        ]);
    }

    // ---- sign-up --------------------------------------------------------------------------------

    private function signUp(): User
    {
        $this->post('/register', [
            'name' => 'New Member',
            'email' => 'new@example.com',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertRedirect();

        return User::where('email', 'new@example.com')->firstOrFail();
    }

    public function test_a_new_sign_up_starts_as_waiting_for_approval(): void
    {
        $user = $this->signUp();

        $this->assertSame('pending', $user->kyc_status);
        $this->assertEquals(now(), $user->kyc_submitted_at);
    }

    public function test_the_gym_can_switch_approval_off_so_new_sign_ups_are_approved_at_once(): void
    {
        config(['gym.kyc.required' => false]);

        $this->assertSame('approved', $this->signUp()->kyc_status);
    }

    public function test_the_status_cannot_be_chosen_by_the_person_signing_up(): void
    {
        $this->post('/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'kyc_status' => 'approved',
        ])->assertRedirect();

        $this->assertSame('pending', User::where('email', 'sneaky@example.com')->value('kyc_status'));
    }

    public function test_accounts_staff_create_are_approved(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'Desk Member',
            'email' => 'desk@example.com',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'is_active' => 1,
            'roles' => [\Spatie\Permission\Models\Role::findByName('customer')->id],
        ]);

        $this->assertSame('approved', User::where('email', 'desk@example.com')->value('kyc_status'));
    }

    // ---- what a waiting member can reach --------------------------------------------------------------

    public function test_a_waiting_member_is_sent_to_the_approval_page_from_every_other_member_page(): void
    {
        $member = $this->waiting();

        foreach (self::LOCKED as $name) {
            $this->actingAs($member)->get(route($name))->assertRedirect(route('kyc.status'));
        }
    }

    public function test_a_waiting_member_sees_the_waiting_message_and_can_still_reach_the_profile(): void
    {
        $member = $this->waiting();

        $this->actingAs($member)->get(route('kyc.status'))
            ->assertOk()
            ->assertSee('Waiting for approval')
            ->assertDontSee('Send for review again');

        $this->actingAs($member)->get(route('profile.edit'))->assertOk();
    }

    public function test_the_menu_of_a_waiting_member_only_has_the_approval_status_and_account_links(): void
    {
        $this->actingAs($this->waiting())->get(route('kyc.status'))
            ->assertOk()
            ->assertSee('Approval status')
            ->assertDontSee(route('my-membership'), false)
            ->assertDontSee(route('my-classes'), false)
            ->assertSee(route('profile.edit'), false);
    }

    public function test_a_waiting_member_asking_for_json_gets_403(): void
    {
        $this->actingAs($this->waiting())->getJson(route('my-classes'))->assertForbidden();
    }

    public function test_an_approved_member_visiting_the_approval_page_goes_to_the_dashboard(): void
    {
        $this->actingAs($this->customer())->get(route('kyc.status'))->assertRedirect(route('dashboard'));
    }

    public function test_staff_are_never_held_back(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk();
    }

    public function test_the_approval_page_needs_a_login(): void
    {
        $this->get(route('kyc.status'))->assertRedirect(route('login'));
        $this->post(route('kyc.resubmit'))->assertRedirect(route('login'));
    }

    // ---- approving ---------------------------------------------------------------------------------

    public function test_staff_approve_a_waiting_member_and_the_member_is_told(): void
    {
        Notification::fake();
        $member = $this->waiting();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.kyc.approve', $member))->assertRedirect();

        $member->refresh();
        $this->assertSame('approved', $member->kyc_status);
        $this->assertEquals(now(), $member->kyc_reviewed_at);
        $this->assertSame($admin->id, $member->kyc_reviewed_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.approved', 'subject_id' => $member->id, 'user_id' => $admin->id]);
        Notification::assertSentTo($member, KycDecisionNotification::class, fn ($n) => $n->status === 'approved');

        $this->actingAs($member)->get(route('dashboard'))->assertOk();
    }

    public function test_a_rejected_member_can_be_approved_later_and_the_reason_is_cleared(): void
    {
        $member = $this->rejected();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))->assertRedirect();

        $member->refresh();
        $this->assertSame('approved', $member->kyc_status);
        $this->assertNull($member->kyc_rejection_reason);
    }

    public function test_approving_someone_already_approved_is_refused(): void
    {
        $member = $this->customer();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))
            ->assertSessionHasErrors('kyc');
    }

    // ---- rejecting ---------------------------------------------------------------------------------

    public function test_staff_reject_with_a_reason_and_the_member_sees_it(): void
    {
        Notification::fake();
        $member = $this->waiting();

        $this->actingAs($this->admin())
            ->post(route('admin.users.kyc.reject', $member), ['reason' => '  The phone number does not work  '])
            ->assertRedirect();

        $member->refresh();
        $this->assertSame('rejected', $member->kyc_status);
        $this->assertSame('The phone number does not work', $member->kyc_rejection_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.rejected', 'subject_id' => $member->id]);
        Notification::assertSentTo($member, KycDecisionNotification::class, fn ($n) => $n->status === 'rejected' && str_contains($n->reason, 'phone number'));

        $this->actingAs($member)->get(route('dashboard'))->assertRedirect(route('kyc.status'));
        $this->actingAs($member)->get(route('kyc.status'))
            ->assertOk()
            ->assertSee('Your sign-up needs a change')
            ->assertSee('The phone number does not work')
            ->assertSee('Send for review again');
    }

    public function test_a_rejection_needs_a_real_reason(): void
    {
        $member = $this->waiting();
        $admin = $this->admin();

        foreach ([null, '', 'no', str_repeat('x', 501)] as $reason) {
            $this->actingAs($admin)->post(route('admin.users.kyc.reject', $member), ['reason' => $reason])
                ->assertSessionHasErrors('reason');
        }

        $this->assertSame('pending', $member->fresh()->kyc_status);
    }

    public function test_only_a_waiting_member_can_be_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.users.kyc.reject', $this->customer()), ['reason' => 'Changed my mind'])
            ->assertSessionHasErrors('kyc');
    }

    // ---- trying again ---------------------------------------------------------------------------------

    public function test_a_rejected_member_sends_the_sign_up_for_review_again(): void
    {
        $member = $this->rejected();

        $this->actingAs($member)->post(route('kyc.resubmit'))->assertRedirect(route('kyc.status'));

        $member->refresh();
        $this->assertSame('pending', $member->kyc_status);
        $this->assertNull($member->kyc_rejection_reason);
        $this->assertNull($member->kyc_reviewed_at);
        $this->assertEquals(now(), $member->kyc_submitted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.resubmitted', 'subject_id' => $member->id, 'user_id' => $member->id]);
    }

    public function test_only_a_rejected_member_can_resubmit(): void
    {
        $this->actingAs($this->waiting())->post(route('kyc.resubmit'))->assertSessionHasErrors('kyc');
        $this->actingAs($this->customer())->post(route('kyc.resubmit'))->assertSessionHasErrors('kyc');
    }

    // ---- who may review --------------------------------------------------------------------------------

    public function test_a_member_cannot_approve_themselves_or_anyone(): void
    {
        $member = $this->waiting();
        $other = $this->waiting();

        // A waiting member is held on the approval page before they can even try.
        $this->actingAs($member)->post(route('admin.users.kyc.approve', $member))->assertRedirect(route('kyc.status'));
        // An approved member reaches the route but has no permission.
        $this->actingAs($this->customer())->post(route('admin.users.kyc.approve', $other))->assertForbidden();

        $this->assertSame('pending', $member->fresh()->kyc_status);
        $this->assertSame('pending', $other->fresh()->kyc_status);
    }

    public function test_a_trainer_cannot_review_sign_ups_unless_given_the_permission(): void
    {
        $trainer = $this->userWithRole(\App\Enums\RoleName::Trainer);
        $member = $this->waiting();

        $this->actingAs($trainer)->get(route('admin.kyc.index'))->assertForbidden();
        $this->actingAs($trainer)->post(route('admin.users.kyc.approve', $member))->assertForbidden();
        $this->actingAs($trainer)->post(route('admin.users.kyc.reject', $member), ['reason' => 'Not allowed'])->assertForbidden();

        $this->assertSame('pending', $member->fresh()->kyc_status);
    }

    public function test_a_reviewer_may_see_the_queue_but_not_decide_without_the_review_permission(): void
    {
        $viewer = $this->userWithRole(\App\Enums\RoleName::Trainer);
        $viewer->givePermissionTo('kyc.view');
        $member = $this->waiting();

        $this->actingAs($viewer)->get(route('admin.kyc.index'))->assertOk()->assertSee($member->email);
        $this->actingAs($viewer)->post(route('admin.users.kyc.approve', $member))->assertForbidden();
    }

    public function test_staff_accounts_cannot_be_put_through_approval(): void
    {
        $this->actingAs($this->superAdmin())->post(route('admin.users.kyc.approve', $this->admin()))->assertForbidden();
    }

    public function test_the_seeder_gives_admins_but_not_trainers_the_approval_permissions(): void
    {
        $this->assertTrue($this->admin()->can('kyc.review'));
        $this->assertFalse($this->userWithRole(\App\Enums\RoleName::Trainer)->can('kyc.view'));
        $this->assertFalse($this->customer()->can('kyc.view'));
    }

    // ---- the queue and the users list -------------------------------------------------------------------

    public function test_the_queue_lists_the_waiting_oldest_first_and_has_tabs(): void
    {
        $newer = $this->waiting(['name' => 'Newer Nina', 'kyc_submitted_at' => now()->subHour()]);
        $older = $this->waiting(['name' => 'Older Omar', 'kyc_submitted_at' => now()->subDays(3)]);
        $rejected = $this->rejected();

        $this->actingAs($this->admin())->get(route('admin.kyc.index'))
            ->assertOk()
            ->assertSeeInOrder(['Older Omar', 'Newer Nina'])
            ->assertDontSee($rejected->email)
            ->assertSee('Reject…');

        $this->actingAs($this->admin())->get(route('admin.kyc.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee($rejected->email)
            ->assertSee('The phone number does not work')
            ->assertDontSee('Older Omar');
    }

    public function test_the_approved_tab_lists_only_those_staff_approved(): void
    {
        $admin = $this->admin();
        $before = $this->customer(['name' => 'Longtime Lena']);
        $member = $this->waiting(['name' => 'Fresh Faisal']);
        app(KycService::class)->approve($member, $admin);

        $this->actingAs($admin)->get(route('admin.kyc.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee('Fresh Faisal')
            ->assertDontSee('Longtime Lena');
    }

    public function test_an_unknown_tab_shows_the_waiting_list(): void
    {
        $member = $this->waiting(['name' => 'Waiting Wen']);

        $this->actingAs($this->admin())->get(route('admin.kyc.index', ['status' => 'bogus']))
            ->assertOk()->assertSee('Waiting Wen');
    }

    public function test_the_queue_can_be_searched(): void
    {
        $this->waiting(['name' => 'Findable Fay']);
        $this->waiting(['name' => 'Hidden Hal']);

        $this->actingAs($this->admin())->get(route('admin.kyc.index', ['search' => 'Findable']))
            ->assertOk()->assertSee('Findable Fay')->assertDontSee('Hidden Hal');
    }

    public function test_the_users_list_shows_the_approval_and_can_filter_by_it(): void
    {
        $waiting = $this->waiting(['name' => 'Waiting Wes']);
        $approved = $this->customer(['name' => 'Approved Ana']);

        $this->actingAs($this->admin())->get(route('admin.users.index', ['kyc' => 'pending']))
            ->assertOk()
            ->assertSee('Waiting Wes')
            ->assertDontSee('Approved Ana');

        $this->actingAs($this->admin())->get(route('admin.users.index'))
            ->assertOk()->assertSee('Waiting Wes')->assertSee('Approved Ana')->assertSee('Approval');
    }

    public function test_the_member_page_has_an_approval_panel_with_approve_and_reject(): void
    {
        $member = $this->waiting();

        $this->actingAs($this->admin())->get(route('admin.users.show', $member))
            ->assertOk()
            ->assertSee('Sign-up approval')
            ->assertSee(route('admin.users.kyc.approve', $member), false)
            ->assertSee(route('admin.users.kyc.reject', $member), false);

        // An ordinary approved member shows no panel.
        $this->actingAs($this->admin())->get(route('admin.users.show', $this->customer()))
            ->assertOk()->assertDontSee('id="kyc"', false);
    }

    public function test_the_menu_shows_the_approvals_link_with_the_number_waiting(): void
    {
        $this->waiting();
        $this->waiting();

        $this->actingAs($this->admin())->get(route('dashboard'))
            ->assertOk()->assertSee('Sign-up approvals')->assertSee(route('admin.kyc.index'), false);
    }

    public function test_a_blocked_member_cannot_use_the_approval_page(): void
    {
        $member = $this->waiting(['is_active' => false]);

        $this->actingAs($member)->get(route('kyc.status'))->assertRedirect(route('login'));
    }
}
