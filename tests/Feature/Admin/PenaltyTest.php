<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\GymRule;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Penalty;
use App\Models\User;
use App\Notifications\PenaltyIssuedNotification;
use App\Services\PenaltyService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** Gym rules and penalties: rules CRUD, issuing a penalty with proof, acknowledgement, waiving, history and export (A12, C11). */
class PenaltyTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Penalty::PROOF_DISK);
        Storage::fake('public');
        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function rule(array $overrides = []): GymRule
    {
        return GymRule::create($overrides + ['title' => 'Re-rack your weights', 'body' => 'Put weights back after use.', 'sort_order' => 1, 'is_active' => true]);
    }

    private function issue(User $by, User $member, array $overrides = [])
    {
        return $this->actingAs($by)->post(route('admin.users.penalties.store', $member), $overrides + ['reason' => 'Left weights on the floor again']);
    }

    private function penalty(User $member, array $overrides = []): Penalty
    {
        return Penalty::unguarded(fn () => Penalty::create($overrides + [
            'customer_id' => $member->id, 'issued_by' => $this->admin()->id, 'reason' => 'Left weights on the floor', 'status' => Penalty::ISSUED,
        ]));
    }

    // ---- rules ----------------------------------------------------------------------------------------

    public function test_an_admin_manages_the_rules(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.rules.store'), ['title' => 'No phones on the floor', 'body' => 'Phone calls outside please.', 'sort_order' => 2, 'is_active' => '1'])
            ->assertRedirect(route('admin.rules.index'))->assertSessionHasNoErrors();

        $rule = GymRule::firstOrFail();
        $this->assertSame($admin->id, $rule->created_by);
        $this->assertTrue($rule->is_active);

        $this->actingAs($admin)->get(route('admin.rules.index'))->assertOk()->assertSee('No phones on the floor');
        $this->actingAs($admin)->get(route('admin.rules.edit', $rule))->assertOk()->assertSee('Phone calls outside please.');

        $this->actingAs($admin)->put(route('admin.rules.update', $rule), ['title' => 'No phone calls', 'body' => 'Calls outside.', 'sort_order' => 1, 'is_active' => '0'])->assertSessionHasNoErrors();
        $rule->refresh();
        $this->assertSame('No phone calls', $rule->title);
        $this->assertFalse($rule->is_active);

        $this->actingAs($admin)->delete(route('admin.rules.destroy', $rule))->assertRedirect(route('admin.rules.index'));
        $this->assertSame(0, GymRule::count());
    }

    public function test_rule_input_is_checked(): void
    {
        $admin = $this->admin();

        foreach ([['title' => '', 'body' => 'x body'], ['title' => 'ab', 'body' => 'x body'], ['title' => 'Fine title', 'body' => ''], ['title' => 'Fine title', 'body' => str_repeat('x', 2001)], ['title' => 'Fine title', 'body' => 'okay', 'sort_order' => -1]] as $data) {
            $this->actingAs($admin)->post(route('admin.rules.store'), $data)->assertSessionHasErrors();
        }

        $this->assertSame(0, GymRule::count());
    }

    public function test_deleting_a_rule_keeps_the_penalties_issued_under_it(): void
    {
        $member = $this->customer();
        $rule = $this->rule();
        $this->issue($this->admin(), $member, ['rule_id' => $rule->id]);

        $this->actingAs($this->admin())->delete(route('admin.rules.destroy', $rule));

        $penalty = Penalty::firstOrFail();
        $this->assertNull($penalty->rule_id);
        $this->assertSame('Re-rack your weights', $penalty->rule_title);
    }

    public function test_trainers_can_read_the_rules_but_not_change_them(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $rule = $this->rule();

        $this->actingAs($trainer)->get(route('admin.rules.index'))->assertOk()->assertSee('Re-rack your weights')->assertDontSee('+ Add rule');
        $this->actingAs($trainer)->get(route('admin.rules.create'))->assertForbidden();
        $this->actingAs($trainer)->post(route('admin.rules.store'), ['title' => 'Trainer rule', 'body' => 'Not allowed'])->assertForbidden();
        $this->actingAs($trainer)->put(route('admin.rules.update', $rule), ['title' => 'Changed', 'body' => 'Changed'])->assertForbidden();
        $this->actingAs($trainer)->delete(route('admin.rules.destroy', $rule))->assertForbidden();
    }

    // ---- issuing ----------------------------------------------------------------------------------------

    public function test_staff_issue_a_penalty_with_a_proof_and_the_member_is_told(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $member = $this->customer(['name' => 'Priya Sharma']);
        $rule = $this->rule();

        $this->issue($admin, $member, [
            'rule_id' => $rule->id, 'amount' => '250', 'proof' => UploadedFile::fake()->image('proof.jpg', 300, 300),
        ])->assertRedirect(route('admin.users.show', ['user' => $member, 'tab' => 'penalties']))->assertSessionHasNoErrors();

        $penalty = Penalty::firstOrFail();
        $this->assertSame($member->id, $penalty->customer_id);
        $this->assertSame($admin->id, $penalty->issued_by);
        $this->assertSame('Re-rack your weights', $penalty->rule_title);
        $this->assertSame('Left weights on the floor again', $penalty->reason);
        $this->assertEquals(250, $penalty->amount);
        $this->assertSame(Penalty::ISSUED, $penalty->status);
        $this->assertStringStartsWith('penalties/'.$member->id.'/', $penalty->proof_path);
        Storage::disk(Penalty::PROOF_DISK)->assertExists($penalty->proof_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        Notification::assertSentTo($member, PenaltyIssuedNotification::class, fn ($n) => $n->penalty->is($penalty));
        $this->assertDatabaseHas('audit_logs', ['action' => 'penalty.issued', 'user_id' => $admin->id]);
    }

    public function test_the_rule_the_proof_and_the_amount_are_optional(): void
    {
        $this->issue($this->admin(), $this->customer())->assertSessionHasNoErrors();

        $penalty = Penalty::firstOrFail();
        $this->assertNull($penalty->rule_id);
        $this->assertNull($penalty->proof_path);
        $this->assertNull($penalty->amount);
    }

    public function test_penalty_input_is_checked(): void
    {
        $admin = $this->admin();
        $member = $this->customer();

        $this->issue($admin, $member, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->issue($admin, $member, ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->issue($admin, $member, ['reason' => str_repeat('x', 1001)])->assertSessionHasErrors('reason');
        $this->issue($admin, $member, ['amount' => -5])->assertSessionHasErrors('amount');
        $this->issue($admin, $member, ['amount' => 'lots'])->assertSessionHasErrors('amount');
        $this->issue($admin, $member, ['rule_id' => 9999])->assertSessionHasErrors('rule_id');
        $this->issue($admin, $member, ['proof' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('proof');
        $this->issue($admin, $member, ['proof' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')])->assertSessionHasErrors('proof');

        $this->assertSame(0, Penalty::count());
        $this->assertSame([], Storage::disk(Penalty::PROOF_DISK)->allFiles());
    }

    public function test_only_members_can_be_given_a_penalty(): void
    {
        $this->issue($this->admin(), $this->userWithRole(RoleName::Trainer))->assertNotFound();
        $this->assertSame(0, Penalty::count());
    }

    public function test_a_mail_problem_does_not_undo_the_penalty(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail server down'));
        $member = $this->customer();

        $this->issue($this->admin(), $member)->assertSessionHasNoErrors();

        $this->assertSame(1, Penalty::count());
    }

    public function test_the_text_is_stored_encrypted_and_the_log_never_holds_it(): void
    {
        $member = $this->customer();
        $this->issue($this->admin(), $member, ['reason' => 'Shouted at another member badly'])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('Shouted', DB::table('penalties')->value('reason'));

        $logs = \App\Models\AuditLog::where('subject_type', (new Penalty)->getMorphClass())->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $log) {
            $this->assertStringNotContainsString('Shouted', json_encode($log->changes).$log->description);
        }
    }

    // ---- who may use the staff side -----------------------------------------------------------------------------

    public function test_trainers_and_customers_cannot_issue_waive_or_list_penalties(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);

        foreach ([$this->userWithRole(RoleName::Trainer), $this->customer()] as $user) {
            $this->issue($user, $member)->assertForbidden();
            $this->actingAs($user)->post(route('admin.penalties.waive', $penalty), ['reason' => 'trying it on'])->assertForbidden();
            $this->actingAs($user)->get(route('admin.penalties.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.penalties.export'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.penalties.proof', $penalty))->assertForbidden();
        }

        $this->assertSame(1, Penalty::count());
        $this->assertSame(Penalty::ISSUED, $penalty->fresh()->status);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $penalty = $this->penalty($this->customer());

        $this->get(route('admin.penalties.index'))->assertRedirect(route('login'));
        $this->get(route('admin.penalties.proof', $penalty))->assertRedirect(route('login'));
        $this->get(route('my-rules'))->assertRedirect(route('login'));
    }

    public function test_the_seeder_gives_admins_the_penalty_permissions_and_customers_the_member_ones(): void
    {
        $admin = $this->admin();
        foreach (['view', 'create', 'waive', 'export'] as $action) {
            $this->assertTrue($admin->can("penalties.{$action}"));
        }
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $this->assertTrue($admin->can("rules.{$action}"));
        }

        $trainer = $this->userWithRole(RoleName::Trainer);
        $this->assertFalse($trainer->can('penalties.view'));
        $this->assertTrue($trainer->can('rules.view'));

        $customer = $this->customer();
        $this->assertTrue($customer->can('my_rules.view'));
        $this->assertTrue($customer->can('my_rules.acknowledge'));
        $this->assertFalse($customer->can('penalties.create'));
    }

    // ---- waiving ----------------------------------------------------------------------------------------------

    public function test_staff_waive_a_penalty_with_a_reason(): void
    {
        $admin = $this->admin();
        $penalty = $this->penalty($this->customer());

        $this->actingAs($admin)->post(route('admin.penalties.waive', $penalty), ['reason' => 'It was a misunderstanding'])->assertRedirect()->assertSessionHasNoErrors();

        $penalty->refresh();
        $this->assertSame(Penalty::WAIVED, $penalty->status);
        $this->assertSame($admin->id, $penalty->waived_by);
        $this->assertSame('It was a misunderstanding', $penalty->waive_reason);
        $this->assertEquals(now(), $penalty->waived_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'penalty.waived', 'user_id' => $admin->id]);
    }

    public function test_a_waiver_needs_a_reason_and_only_happens_once(): void
    {
        $admin = $this->admin();
        $penalty = $this->penalty($this->customer());

        $this->actingAs($admin)->post(route('admin.penalties.waive', $penalty), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.penalties.waive', $penalty), ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->assertSame(Penalty::ISSUED, $penalty->fresh()->status);

        $this->actingAs($admin)->post(route('admin.penalties.waive', $penalty), ['reason' => 'Forgiven this time']);
        $this->actingAs($admin)->post(route('admin.penalties.waive', $penalty), ['reason' => 'Forgiven again'])->assertSessionHasErrors('penalty');
        $this->assertSame('Forgiven this time', $penalty->fresh()->waive_reason);
    }

    public function test_an_acknowledged_penalty_can_still_be_waived(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);
        app(PenaltyService::class)->acknowledge($penalty, $member, null);

        $this->actingAs($this->admin())->post(route('admin.penalties.waive', $penalty->fresh()), ['reason' => 'Cleared after a talk'])->assertSessionHasNoErrors();

        $this->assertSame(Penalty::WAIVED, $penalty->fresh()->status);
    }

    // ---- the member --------------------------------------------------------------------------------------------

    public function test_a_member_reads_the_rules_and_their_penalties(): void
    {
        $member = $this->customer();
        $this->rule(['title' => 'Active rule', 'sort_order' => 2]);
        $this->rule(['title' => 'Hidden rule', 'is_active' => false]);
        $this->rule(['title' => 'First rule', 'sort_order' => 1]);
        $this->penalty($member, ['rule_title' => 'Active rule', 'reason' => 'Left weights', 'amount' => 200]);
        $this->penalty($this->customer(), ['reason' => 'Someone elses penalty']);

        $this->actingAs($member)->get(route('my-rules'))
            ->assertOk()
            ->assertSeeInOrder(['First rule', 'Active rule'])
            ->assertDontSee('Hidden rule')
            ->assertSee('Left weights')->assertSee('₹200')->assertSee('I have read this')
            ->assertDontSee('Someone elses penalty');
    }

    public function test_a_member_with_nothing_issued_sees_only_the_rules(): void
    {
        $this->rule();

        $this->actingAs($this->customer())->get(route('my-rules'))->assertOk()->assertSee('Re-rack your weights')->assertDontSee('My penalties');
    }

    public function test_a_member_acknowledges_with_an_answer(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);

        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty), ['response' => 'I was in a hurry, sorry'])
            ->assertRedirect(route('my-rules'))->assertSessionHasNoErrors();

        $penalty->refresh();
        $this->assertSame(Penalty::ACKNOWLEDGED, $penalty->status);
        $this->assertSame('I was in a hurry, sorry', $penalty->member_response);
        $this->assertEquals(now(), $penalty->acknowledged_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'penalty.acknowledged', 'user_id' => $member->id]);

        // Staff see the answer.
        $this->actingAs($this->admin())->get(route('admin.users.show', ['user' => $member, 'tab' => 'penalties']))->assertOk()->assertSee('I was in a hurry, sorry');
    }

    public function test_the_answer_is_optional_and_acknowledging_happens_once(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);

        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty))->assertSessionHasNoErrors();
        $this->assertNull($penalty->fresh()->member_response);

        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty), ['response' => 'changed my mind'])->assertSessionHasErrors('penalty');
        $this->assertNull($penalty->fresh()->member_response);
    }

    public function test_a_waived_penalty_cannot_be_acknowledged(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member, ['status' => Penalty::WAIVED, 'waive_reason' => 'Mistake']);

        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty))->assertSessionHasErrors('penalty');
        $this->assertSame(Penalty::WAIVED, $penalty->fresh()->status);

        $this->actingAs($member)->get(route('my-rules'))->assertOk()->assertSee('The gym waived this penalty')->assertDontSee('I have read this');
    }

    public function test_a_member_cannot_acknowledge_or_open_someone_elses_penalty(): void
    {
        $member = $this->customer();
        $other = $this->customer();
        $penalty = $this->penalty($other, ['proof_path' => 'penalties/'.$other->id.'/p.jpg']);
        Storage::disk(Penalty::PROOF_DISK)->put($penalty->proof_path, 'x');

        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty))->assertNotFound();
        $this->actingAs($member)->get(route('my-rules.proof', $penalty))->assertNotFound();
        $this->assertSame(Penalty::ISSUED, $penalty->fresh()->status);
    }

    public function test_the_member_permission_to_acknowledge_is_enforced(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);
        \Spatie\Permission\Models\Role::findByName('customer')->revokePermissionTo('my_rules.acknowledge');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($member)->get(route('my-rules'))->assertOk()->assertDontSee('I have read this');
        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty))->assertForbidden();
    }

    public function test_the_member_menu_shows_how_many_penalties_wait_for_them(): void
    {
        $member = $this->customer();
        $this->penalty($member);
        $this->penalty($member, ['status' => Penalty::ACKNOWLEDGED]);

        $this->actingAs($member)->get(route('my-fitness'))->assertOk()->assertSee('Gym rules')->assertSee('bg-amber-500/20', false);

        Penalty::query()->update(['status' => Penalty::ACKNOWLEDGED]);
        $this->actingAs($member)->get(route('my-fitness'))->assertOk()->assertDontSee('bg-amber-500/20', false);
    }

    public function test_an_expired_member_can_still_read_and_acknowledge(): void
    {
        $member = $this->customer();
        Membership::create([
            'customer_id' => $member->id,
            'plan_id' => MembershipPlan::factory()->create(['duration_days' => 30, 'grace_days' => 0])->id,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);
        $penalty = $this->penalty($member);

        $this->actingAs($member)->get(route('my-schedule'))->assertRedirect(route('my-membership'));
        $this->actingAs($member)->get(route('my-rules'))->assertOk();
        $this->actingAs($member)->post(route('my-rules.acknowledge', $penalty))->assertSessionHasNoErrors();
        $this->assertSame(Penalty::ACKNOWLEDGED, $penalty->fresh()->status);
    }

    public function test_a_member_waiting_for_approval_cannot_open_the_page(): void
    {
        $this->actingAs($this->customer(['kyc_status' => 'pending']))->get(route('my-rules'))->assertRedirect(route('kyc.status'));
    }

    // ---- the proof file ----------------------------------------------------------------------------------------------

    public function test_staff_and_the_member_open_the_proof_through_checked_links(): void
    {
        $member = $this->customer();
        $this->issue($this->admin(), $member, ['proof' => UploadedFile::fake()->image('proof.png', 200, 200)]);
        $penalty = Penalty::firstOrFail();

        $staff = $this->actingAs($this->admin())->get(route('admin.penalties.proof', $penalty));
        $staff->assertOk();
        $this->assertStringContainsString('no-store', $staff->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $staff->headers->get('X-Content-Type-Options'));

        $this->actingAs($member)->get(route('my-rules.proof', $penalty))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'penalty.proof_viewed', 'subject_id' => $penalty->id]);
    }

    public function test_a_penalty_without_a_file_has_no_proof_to_open(): void
    {
        $member = $this->customer();
        $penalty = $this->penalty($member);
        $missing = $this->penalty($member, ['proof_path' => 'penalties/'.$member->id.'/gone.jpg']);

        $this->actingAs($this->admin())->get(route('admin.penalties.proof', $penalty))->assertNotFound();
        $this->actingAs($this->admin())->get(route('admin.penalties.proof', $missing))->assertNotFound();
        $this->actingAs($member)->get(route('my-rules.proof', $penalty))->assertNotFound();
    }

    // ---- history, list and export ---------------------------------------------------------------------------------------

    public function test_the_members_penalties_tab_shows_the_history_with_the_issue_form(): void
    {
        $member = $this->customer(['name' => 'Priya Sharma']);
        $this->rule();
        $this->penalty($member, ['rule_title' => 'Re-rack your weights', 'reason' => 'Left weights', 'amount' => 100]);
        $this->penalty($member, ['reason' => 'Waived one', 'status' => Penalty::WAIVED, 'waive_reason' => 'Mistake made', 'waived_at' => now(), 'waived_by' => $this->admin()->id]);

        $this->actingAs($this->admin())->get(route('admin.users.show', ['user' => $member, 'tab' => 'penalties']))
            ->assertOk()
            ->assertSee('Issue a penalty')->assertSee('Left weights')->assertSee('Waiting for the member')
            ->assertSee('Waived one')->assertSee('Mistake made')->assertSee('₹100');
    }

    public function test_the_list_can_be_filtered(): void
    {
        $priya = $this->customer(['name' => 'Priya Sharma']);
        $omar = $this->customer(['name' => 'Omar Khan']);
        $this->penalty($priya, ['reason' => 'Priya issue', 'created_at' => '2026-11-10 09:00']);
        $this->penalty($omar, ['reason' => 'Omar issue', 'status' => Penalty::ACKNOWLEDGED, 'created_at' => '2026-11-18 09:00']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.penalties.index'))->assertOk()->assertSee('Priya issue')->assertSee('Omar issue');
        $this->actingAs($admin)->get(route('admin.penalties.index', ['search' => 'Priya']))->assertSee('Priya issue')->assertDontSee('Omar issue');
        $this->actingAs($admin)->get(route('admin.penalties.index', ['status' => 'acknowledged']))->assertSee('Omar issue')->assertDontSee('Priya issue');
        $this->actingAs($admin)->get(route('admin.penalties.index', ['from' => '2026-11-15', 'to' => '2026-11-19']))->assertSee('Omar issue')->assertDontSee('Priya issue');
        $this->actingAs($admin)->get(route('admin.penalties.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
    }

    public function test_the_csv_export_has_one_row_per_penalty_and_respects_the_filters(): void
    {
        $priya = $this->customer(['name' => 'Priya Sharma']);
        $omar = $this->customer(['name' => 'Omar Khan']);
        $this->penalty($priya, ['rule_title' => 'Re-rack', 'reason' => 'Left weights', 'amount' => 200]);
        $this->penalty($omar, ['reason' => 'Loud music']);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.penalties.export'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('"Issued on",Member,Email,Rule,Reason,Amount,Status', $csv);
        $this->assertStringContainsString('"Priya Sharma"', str_replace('Priya Sharma', '"Priya Sharma"', $csv));
        $this->assertStringContainsString('Left weights', $csv);
        $this->assertStringContainsString('200.00', $csv);
        $this->assertStringContainsString('Loud music', $csv);

        $filtered = $this->actingAs($admin)->get(route('admin.penalties.export', ['search' => 'Omar']))->streamedContent();
        $this->assertStringContainsString('Loud music', $filtered);
        $this->assertStringNotContainsString('Left weights', $filtered);
        $this->assertDatabaseHas('audit_logs', ['action' => 'penalty.export']);
    }

    public function test_the_csv_defuses_formulas(): void
    {
        $this->penalty($this->customer(), ['reason' => '=HYPERLINK("http://evil.example","click")']);

        $csv = $this->actingAs($this->admin())->get(route('admin.penalties.export'))->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
    }

    public function test_the_menus_link_to_the_new_pages(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee(route('admin.rules.index'), false)->assertSee(route('admin.penalties.index'), false);

        $trainerPage = $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertOk();
        $trainerPage->assertSee(route('admin.rules.index'), false)->assertDontSee(route('admin.penalties.index'), false);

        $this->actingAs($this->customer())->get(route('my-fitness'))->assertOk()->assertSee(route('my-rules'), false);
    }
}
