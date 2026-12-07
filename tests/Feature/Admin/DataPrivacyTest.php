<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\ClientMessage;
use App\Models\ClientNote;
use App\Models\DataRequest;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\KycDetail;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Notifications\DataDeletionDeclinedNotification;
use App\Notifications\DataErasedNotification;
use App\Services\DataExport;
use App\Support\Audit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use ZipArchive;

/**
 * A member downloads their data, or asks for their account to be deleted (C17).
 * Erasing cannot be undone, so these tests check both halves: what must be gone, and what must be left alone.
 */
class DataPrivacyTest extends RbacTestCase
{
    private const SECRET = 'Zebra-secret-detail';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00', config('app.timezone')));
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function plan(): MembershipPlan
    {
        return MembershipPlan::where('name', 'Monthly')->first() ?? MembershipPlan::factory()->create(['name' => 'Monthly', 'price' => 1500, 'duration_days' => 90]);
    }

    private function membership(User $member, array $o = []): Membership
    {
        return Membership::create($o + [
            'customer_id' => $member->id, 'plan_id' => $this->plan()->id, 'starts_on' => '2026-08-01', 'ends_on' => '2026-10-29',
            'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
    }

    private function payment(User $member, ?Membership $membership = null, array $o = []): Payment
    {
        return Payment::create($o + [
            'customer_id' => $member->id, 'membership_id' => $membership?->id, 'plan_id' => $this->plan()->id, 'amount' => 1500, 'method' => 'cash',
            'status' => Payment::STATUS_PAID, 'description' => 'Monthly membership', 'receipt_number' => 'RCPT-2026-'.str_pad((string) (Payment::count() + 1), 6, '0', STR_PAD_LEFT), 'paid_at' => '2026-08-01 09:00:00',
        ]);
    }

    /** A member with something in nearly every corner of the app. */
    private function fullMember(string $name = 'Meera Iyer', string $email = 'meera.iyer@example.com'): User
    {
        $member = $this->customer(['name' => $name, 'email' => $email, 'phone' => '9876501234', 'address' => '12 '.self::SECRET.' Road', 'date_of_birth' => '1994-04-02', 'gender' => 'female']);
        $staff = $this->userWithRole(RoleName::Admin, ['name' => 'Desk Person']);

        Storage::disk('public')->put("avatars/{$member->id}.jpg", 'avatar');
        Storage::disk('local')->put("kyc/{$member->id}/id.pdf", 'id proof');
        Storage::disk('local')->put("penalties/{$member->id}/proof.jpg", 'proof');
        $member->forceFill(['avatar' => "avatars/{$member->id}.jpg"])->saveQuietly();

        KycDetail::create(['user_id' => $member->id, 'id_type' => 'passport', 'id_proof_path' => "kyc/{$member->id}/id.pdf", 'emergency_contact_name' => self::SECRET.' Contact', 'emergency_contact_phone' => '9000000000', 'marital_status' => 'single']);
        $member->fitnessProfile()->create(['limitations' => ['knee'], 'notes' => self::SECRET.' profile', 'tracks_cycle' => true, 'last_period_start' => '2026-11-20']);
        BodyMeasurement::create(['customer_id' => $member->id, 'measured_on' => '2026-11-01', 'weight_kg' => 61.5, 'notes' => self::SECRET.' body']);

        $membership = $this->membership($member, ['notes' => self::SECRET.' desk note']);
        $this->payment($member, $membership);
        Attendance::create(['customer_id' => $member->id, 'membership_id' => $membership->id, 'checked_in_at' => '2026-09-01 07:00', 'checked_out_at' => '2026-09-01 08:00', 'was_override' => true, 'override_reason' => self::SECRET.' override']);

        $item = ScheduledExercise::create(['customer_id' => $member->id, 'exercise_id' => Exercise::factory()->create(['name' => 'Goblet Squat '.$member->id])->id, 'day_of_week' => 2, 'sets' => 3, 'reps' => 10]);
        ExerciseCompletion::create(['customer_id' => $member->id, 'scheduled_exercise_id' => $item->id, 'completed_on' => '2026-11-24']);

        ClientNote::create(['customer_id' => $member->id, 'author_id' => $staff->id, 'type' => 'session', 'body' => self::SECRET.' staff note', 'noted_on' => '2026-11-01']);
        ClientMessage::create(['customer_id' => $member->id, 'sender_id' => $staff->id, 'body' => 'See you Monday']);
        Penalty::create(['customer_id' => $member->id, 'issued_by' => $staff->id, 'rule_title' => 'Towel rule', 'reason' => 'No towel', 'proof_path' => "penalties/{$member->id}/proof.jpg", 'status' => 'acknowledged']);
        $ticket = FeedbackTicket::create(['customer_id' => $member->id, 'kind' => 'complaint', 'subject' => 'Showers', 'body' => 'The water is cold']);
        FeedbackReply::create(['ticket_id' => $ticket->id, 'user_id' => $staff->id, 'from_staff' => true, 'body' => 'Fixed today']);

        // Audit lines of the kinds the app writes: the member's own, and a staff one that names them.
        Audit::record('auth.login', $member, "{$member->email} signed in", [], $member->id);
        Audit::record('attendance.deleted', null, "Visit of {$member->name} on 01 Sep 2026 07:00 deleted", [], $staff->id);

        return $member->fresh();
    }

    private function ask(User $member, array $data = [])
    {
        return $this->actingAs($member)->from(route('my-data'))->post(route('my-data.deletion'), $data + ['password' => 'password', 'understood' => 1, 'reason' => 'Moving away']);
    }

    private function asked(User $member): DataRequest
    {
        $this->ask($member)->assertSessionHasNoErrors();

        return DataRequest::where('customer_id', $member->id)->latest('id')->firstOrFail();
    }

    private function erase(DataRequest $request, array $data = [], ?User $staff = null)
    {
        return $this->actingAs($staff ?? $this->admin())->from(route('admin.data-requests.index'))
            ->post(route('admin.data-requests.approve', $request), $data + ['confirm' => 'ERASE']);
    }

    private function revoke(RoleName $role, string $permission): void
    {
        Role::findByName($role->value)->revokePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array<string, string> file name => contents */
    private function unzip(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $zip->open($path);
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }

        $zip->close();
        unlink($path);

        return $files;
    }

    // ---- download my data --------------------------------------------------------------------------------

    public function test_the_page_offers_both_things_and_is_in_the_menu(): void
    {
        $me = $this->customer();

        $this->actingAs($me)->get(route('my-data'))->assertOk()->assertSee('Download my data')->assertSee('Delete my account')->assertSee('cannot be undone');
        $this->actingAs($me)->get(route('dashboard'))->assertSee('Privacy and my data');
    }

    public function test_the_download_needs_my_password(): void
    {
        $me = $this->customer();

        $this->actingAs($me)->from(route('my-data'))->post(route('my-data.export'), ['password' => 'wrong'])
            ->assertRedirect(route('my-data'))->assertSessionHasErrorsIn('export', 'password');
        $this->actingAs($me)->post(route('my-data.export'))->assertSessionHasErrorsIn('export', 'password');
        $this->assertSame(0, AuditLog::where('action', 'privacy.exported')->count());
    }

    public function test_the_download_holds_my_records_and_my_files(): void
    {
        $me = $this->fullMember();

        $response = $this->actingAs($me)->post(route('my-data.export'), ['password' => 'password'])->assertOk();

        $this->assertStringContainsString('my-data-2026-12-01.zip', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $path = $response->baseResponse->getFile()->getPathname();
        $files = $this->unzip(file_get_contents($path));
        @unlink($path);

        $this->assertSame('avatar', $files['files/profile-picture.jpg']);
        $this->assertSame('id proof', $files['files/id-proof.pdf']);
        $this->assertSame('proof', $files['files/penalty-proof-1.jpg']);
        $this->assertArrayHasKey('README.txt', $files);

        $data = json_decode($files['data.json'], true);
        $this->assertSame('meera.iyer@example.com', $data['account']['email']);
        $this->assertSame(self::SECRET.' profile', $data['fitness_profile']['notes']);
        $this->assertSame('2026-11-20', $data['fitness_profile']['cycle']['last_period_start']);
        $this->assertSame('Monthly', $data['memberships'][0]['plan']);
        $this->assertSame('RCPT-2026-000001', $data['payments'][0]['receipt_number']);
        // Stored encrypted, handed over readable.
        $this->assertSame('See you Monday', $data['messages_from_the_gym'][0]['body']);
        $this->assertSame('No towel', $data['penalties'][0]['reason']);
        $this->assertSame('The water is cold', $data['feedback'][0]['body']);
        $this->assertSame('Fixed today', $data['feedback'][0]['replies'][0]['body']);
        $this->assertSame('2026-11-24', $data['exercises_done'][0]['done_on']);
        $this->assertContains('auth.login', array_column($data['account_activity'], 'action'));
        $this->assertSame(1, AuditLog::where('action', 'privacy.exported')->where('user_id', $me->id)->count());
    }

    public function test_the_download_leaves_out_secrets_staff_notes_and_internal_numbers(): void
    {
        $me = $this->fullMember();
        $me->forceFill(['two_factor_secret' => 'TOTPSECRETVALUE'])->saveQuietly();

        $json = json_encode(app(DataExport::class)->data($me->fresh()));

        foreach ([self::SECRET.' staff note', self::SECRET.' desk note', self::SECRET.' override', 'Desk Person', 'TOTPSECRETVALUE', $me->password, 'id_proof_path', 'proof_path', 'issued_by', 'sender_id', 'customer_id'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json, $hidden);
        }
    }

    public function test_the_download_never_holds_anyone_elses_data(): void
    {
        $me = $this->customer(['name' => 'Only Me', 'email' => 'only.me@example.com']);
        $this->fullMember('Other Person', 'other.person@example.com');

        $data = app(DataExport::class)->data($me);
        $json = json_encode($data);

        $this->assertStringNotContainsString('Other Person', $json);
        $this->assertStringNotContainsString('other.person@example.com', $json);
        $this->assertStringNotContainsString('The water is cold', $json);

        foreach (['memberships', 'payments', 'visits', 'workout_plan', 'messages_from_the_gym', 'penalties', 'feedback', 'body_measurements'] as $section) {
            $this->assertSame([], $data[$section], $section);
        }
    }

    public function test_the_export_works_while_expired_waiting_for_approval_or_closed_out(): void
    {
        $me = $this->customer();
        $this->membership($me); // ended in October
        $me->forceFill(['kyc_status' => 'pending'])->saveQuietly();

        $this->actingAs($me)->get(route('my-data'))->assertOk();
        $response = $this->actingAs($me)->post(route('my-data.export'), ['password' => 'password'])->assertOk();
        @unlink($response->baseResponse->getFile()->getPathname());
    }

    // ---- asking ------------------------------------------------------------------------------------------

    public function test_a_member_asks_and_nothing_is_deleted_yet(): void
    {
        $me = $this->fullMember();

        $this->ask($me)->assertRedirect(route('my-data'))->assertSessionHas('success');

        $request = DataRequest::sole();
        $this->assertSame([DataRequest::PENDING, 'Moving away'], [$request->status, $request->reason]);
        $this->assertNotSame('Moving away', DB::table('data_requests')->value('reason'), 'stored encrypted');
        $this->assertSame('Meera Iyer', $me->fresh()->name);
        $this->assertSame(1, BodyMeasurement::where('customer_id', $me->id)->count());
        $this->actingAs($me)->get(route('my-data'))->assertSee('Your request is waiting')->assertSee('Withdraw');
    }

    public function test_asking_needs_the_password_and_the_tick(): void
    {
        $me = $this->customer();

        $this->ask($me, ['password' => 'wrong'])->assertSessionHasErrorsIn('deletion', 'password');
        $this->ask($me, ['understood' => null])->assertSessionHasErrorsIn('deletion', 'understood');
        $this->ask($me, ['reason' => str_repeat('a', 501)])->assertSessionHasErrorsIn('deletion', 'reason');
        $this->assertSame(0, DataRequest::count());
    }

    public function test_only_one_request_waits_at_a_time_and_it_can_be_withdrawn(): void
    {
        $me = $this->customer();
        $request = $this->asked($me);

        $this->ask($me)->assertSessionHasErrors('request');
        $this->assertSame(1, DataRequest::count());

        $this->actingAs($me)->post(route('my-data.withdraw', $request))->assertRedirect(route('my-data'));
        $this->assertSame(DataRequest::WITHDRAWN, $request->fresh()->status);

        $this->erase($request)->assertSessionHasErrors('request');
        $this->assertNull($me->fresh()->erased_at);
        $this->asked($me); // may ask again
    }

    public function test_nobody_can_withdraw_someone_elses_request(): void
    {
        $request = $this->asked($this->customer());

        $this->actingAs($this->customer())->post(route('my-data.withdraw', $request))->assertNotFound();
        $this->assertSame(DataRequest::PENDING, $request->fresh()->status);
    }

    public function test_members_use_the_request_instead_of_the_old_instant_delete(): void
    {
        $me = $this->customer();

        $this->actingAs($me)->get(route('profile.edit'))->assertSee('Open Privacy and my data')->assertDontSee('Delete Account');
        $this->actingAs($me)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('my-data'));
        $this->assertNotSoftDeleted($me);
        $this->assertAuthenticated();
    }

    public function test_staff_still_see_the_close_button_with_honest_wording(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('profile.edit'))
            ->assertSee('Delete Account')->assertSee('The records linked to it are kept')->assertDontSee('permanently deleted');
    }

    public function test_an_account_with_a_staff_role_cannot_be_erased_this_way(): void
    {
        $both = $this->customer();
        $both->assignRole(RoleName::Trainer->value);

        $this->actingAs($both)->get(route('my-data'))->assertOk()->assertDontSee('Ask the gym to delete my account');
        $this->ask($both)->assertSessionHasErrors('request');
        $this->assertSame(0, DataRequest::count());
    }

    public function test_permissions_control_the_member_side(): void
    {
        $me = $this->customer();
        $this->revoke(RoleName::Customer, 'my_data.export');
        $this->actingAs($me->fresh())->post(route('my-data.export'), ['password' => 'password'])->assertForbidden();
        $this->actingAs($me->fresh())->get(route('my-data'))->assertDontSee('Download my data');

        $this->revoke(RoleName::Customer, 'my_data.delete_request');
        $this->ask($me->fresh())->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('my-data'))->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('my-data'))->assertRedirect(route('login'));
        $this->post(route('my-data.export'))->assertRedirect(route('login'));
    }

    // ---- staff -------------------------------------------------------------------------------------------

    public function test_the_queue_shows_who_asked_with_warnings_and_a_menu_count(): void
    {
        $me = $this->fullMember();
        $this->membership($me, ['starts_on' => '2026-11-01', 'ends_on' => '2027-01-29']);
        Penalty::create(['customer_id' => $me->id, 'reason' => 'Damage', 'amount' => 500, 'status' => 'issued']);
        $this->asked($me);

        $this->actingAs($this->admin())->get(route('admin.data-requests.index'))
            ->assertOk()->assertSee('Meera Iyer')->assertSee('Moving away')->assertSee('A membership is still running')
            ->assertSee('penalties with fines of')->assertSee('Waiting (1)')->assertSee('Type');
    }

    public function test_only_staff_with_the_permission_see_and_erase(): void
    {
        $request = $this->asked($this->customer());
        $trainer = $this->userWithRole(RoleName::Trainer);

        $this->actingAs($trainer)->get(route('admin.data-requests.index'))->assertForbidden();
        $this->erase($request, staff: $trainer)->assertForbidden();

        $this->revoke(RoleName::Admin, 'data_requests.erase');
        $viewer = $this->admin();
        $this->actingAs($viewer)->get(route('admin.data-requests.index'))->assertOk()->assertDontSee('Erase for good');
        $this->erase($request, staff: $viewer)->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.data-requests.decline', $request), ['note' => 'No'])->assertForbidden();
        $this->assertSame(DataRequest::PENDING, $request->fresh()->status);
    }

    public function test_declining_needs_a_reason_and_tells_the_member(): void
    {
        $me = $this->customer();
        $request = $this->asked($me);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.data-requests.decline', $request), [])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('admin.data-requests.decline', $request), ['note' => 'Please return your locker key first'])->assertSessionHas('success');

        $this->assertSame(DataRequest::DECLINED, $request->fresh()->status);
        $this->assertNull($me->fresh()->erased_at);
        Notification::assertSentTo($me, DataDeletionDeclinedNotification::class);
        $this->actingAs($me)->get(route('my-data'))->assertSee('Please return your locker key first');
    }

    public function test_erasing_needs_the_word_typed(): void
    {
        $me = $this->fullMember();
        $request = $this->asked($me);

        $this->erase($request, ['confirm' => 'erase'])->assertSessionHasErrors('confirm');
        $this->erase($request, ['confirm' => ''])->assertSessionHasErrors('confirm');
        $this->assertNull($me->fresh()->erased_at);
    }

    public function test_erasing_removes_the_personal_data_and_the_files(): void
    {
        $me = $this->fullMember();
        $id = $me->id;
        $request = $this->asked($me);

        $this->erase($request)->assertSessionHasNoErrors()->assertSessionHas('success');

        $gone = User::withTrashed()->findOrFail($id);
        $this->assertSame(['Deleted member #'.$id, "erased-{$id}@deleted.invalid", null, null, null, null, null, false],
            [$gone->name, $gone->email, $gone->phone, $gone->address, $gone->date_of_birth, $gone->gender, $gone->avatar, $gone->is_active]);
        $this->assertNotNull($gone->erased_at);
        $this->assertNotNull($gone->deleted_at);

        foreach (['kyc_details' => 'user_id', 'fitness_profiles' => 'user_id', 'body_measurements' => 'customer_id', 'scheduled_exercises' => 'customer_id',
            'exercise_completions' => 'customer_id', 'client_notes' => 'customer_id', 'client_messages' => 'customer_id', 'penalties' => 'customer_id', 'feedback_tickets' => 'customer_id'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, $id)->count(), $table);
        }

        $this->assertSame(0, DB::table('feedback_replies')->count());
        Storage::disk('public')->assertMissing("avatars/{$id}.jpg");
        Storage::disk('local')->assertMissing("kyc/{$id}/id.pdf");
        Storage::disk('local')->assertMissing("penalties/{$id}/proof.jpg");

        $request->refresh();
        $this->assertSame([DataRequest::COMPLETED, null, 'Meera Iyer'], [$request->status, $request->reason, $request->billing_name]);
        $this->assertNotSame('Meera Iyer', DB::table('data_requests')->value('billing_name'), 'stored encrypted');
        $this->assertSame(1, $request->summary['body_measurements']);
    }

    public function test_erasing_keeps_the_accounts_and_visit_figures_without_the_details(): void
    {
        $me = $this->fullMember();
        $this->erase($this->asked($me));

        $payment = Payment::where('customer_id', $me->id)->sole();
        $this->assertSame(['RCPT-2026-000001', '1500.00', Payment::STATUS_PAID], [$payment->receipt_number, $payment->amount, $payment->status]);
        $this->assertSame('Deleted member #'.$me->id, $payment->customer->name);
        $this->assertNull(Membership::where('customer_id', $me->id)->sole()->notes);
        $visit = Attendance::where('customer_id', $me->id)->sole();
        $this->assertNull($visit->override_reason);

        // The staff pages that list those records still open.
        $admin = $this->admin();
        foreach ([route('admin.payments.index'), route('admin.payments.show', $payment), route('admin.memberships.index'), route('admin.attendance.index'), route('admin.reports.index'), route('admin.data-requests.index', ['tab' => 'done']), route('admin.users.index', ['status' => 'deleted'])] as $url) {
            $this->assertSame(200, $this->actingAs($admin)->get($url)->getStatusCode(), $url);
        }

        // The audit log is for super admins by default.
        $this->actingAs($this->superAdmin())->get(route('admin.audit.index'))->assertOk();
    }

    public function test_nothing_personal_is_left_anywhere_in_the_database(): void
    {
        $me = $this->fullMember();
        $this->erase($this->asked($me));

        foreach (DB::select("select name from sqlite_master where type = 'table'") as $table) {
            // The one place the name is meant to stay is encrypted, so it cannot show up as text here either.
            $dump = json_encode(DB::table($table->name)->get(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            foreach (['Meera Iyer', 'meera.iyer@example.com', '9876501234', self::SECRET] as $personal) {
                $this->assertStringNotContainsString($personal, $dump, "{$personal} is still in {$table->name}");
            }
        }
    }

    public function test_the_audit_log_keeps_who_did_what_without_the_wording(): void
    {
        $me = $this->fullMember();
        $desk = User::where('name', 'Desk Person')->firstOrFail();
        $bystander = Audit::record('user.updated', $desk, 'Meerabai Iyerson changed shifts', [], $desk->id);

        $this->erase($this->asked($me));

        $staffLine = AuditLog::where('action', 'attendance.deleted')->sole();
        $this->assertSame($desk->id, $staffLine->user_id);
        $this->assertStringContainsString('erased', $staffLine->description);
        $this->assertNotNull($staffLine->ip_address, 'the staff member\'s own address stays');

        $theirs = AuditLog::where('action', 'auth.login')->where('user_id', $me->id)->firstOrFail();
        $this->assertNull($theirs->ip_address);
        $this->assertNull($theirs->user_agent);
        $this->assertNull($theirs->changes);

        $this->assertSame('Meerabai Iyerson changed shifts', $bystander->fresh()->description, 'a longer name that only contains theirs is left alone');
        $this->assertSame(1, AuditLog::where('action', 'privacy.erased')->count());
    }

    public function test_other_members_are_left_alone(): void
    {
        $me = $this->fullMember();
        $other = $this->fullMember('Ravi Kumar', 'ravi.kumar@example.com');

        $this->erase($this->asked($me));

        $other->refresh();
        $this->assertSame(['Ravi Kumar', 'ravi.kumar@example.com', null], [$other->name, $other->email, $other->erased_at]);
        $this->assertSame(1, BodyMeasurement::where('customer_id', $other->id)->count());
        $this->assertSame(1, ScheduledExercise::where('customer_id', $other->id)->count());
        $this->assertSame(1, FeedbackTicket::where('customer_id', $other->id)->count());
        $this->assertSame(self::SECRET.' desk note', Membership::where('customer_id', $other->id)->value('notes'));
        Storage::disk('local')->assertExists("kyc/{$other->id}/id.pdf");
        Storage::disk('public')->assertExists("avatars/{$other->id}.jpg");
        $this->assertSame(1, AuditLog::where('description', 'ravi.kumar@example.com signed in')->count());
    }

    public function test_a_running_membership_must_be_confirmed_and_is_cancelled(): void
    {
        $me = $this->customer();
        $running = $this->membership($me, ['starts_on' => '2026-11-01', 'ends_on' => '2027-01-29', 'auto_renew' => true]);
        $old = $this->membership($me);
        $request = $this->asked($me);

        $this->erase($request)->assertSessionHasErrors('end_membership');
        $this->assertNull($me->fresh()->erased_at);

        $this->erase($request, ['end_membership' => 1])->assertSessionHasNoErrors();

        $this->assertNotNull($running->fresh()->cancelled_at);
        $this->assertFalse((bool) $running->fresh()->auto_renew);
        $this->assertNull($old->fresh()->cancelled_at, 'a finished membership stays finished');
        $this->assertSame(0, Payment::count());
        $this->assertNull($request->fresh()->billing_name, 'no receipts, so no name is kept');
    }

    public function test_an_unanswered_refund_request_stops_the_erase(): void
    {
        $me = $this->customer();
        $payment = $this->payment($me);
        $refund = MembershipRequest::create(['customer_id' => $me->id, 'type' => 'refund', 'payment_id' => $payment->id, 'reason' => 'Money back', 'status' => 'pending']);
        $request = $this->asked($me);

        $this->actingAs($this->admin())->get(route('admin.data-requests.index'))->assertSee('Cannot erase yet')->assertDontSee('Erase for good');
        $this->erase($request)->assertSessionHasErrors('request');
        $this->assertNull($me->fresh()->erased_at);

        $refund->update(['status' => 'declined']);
        $this->erase($request)->assertSessionHasNoErrors();
        $this->assertNotNull(User::withTrashed()->find($me->id)->erased_at);
    }

    public function test_a_payment_just_started_online_stops_the_erase_for_a_while(): void
    {
        $me = $this->customer();
        $this->payment($me, null, ['status' => Payment::STATUS_PENDING, 'method' => 'online', 'receipt_number' => null, 'paid_at' => null]);
        $request = $this->asked($me);

        $this->erase($request)->assertSessionHasErrors('request');

        Carbon::setTestNow(now()->addHours(2));
        $this->erase($request)->assertSessionHasNoErrors();
    }

    public function test_it_cannot_be_run_twice(): void
    {
        $request = $this->asked($this->customer());
        $this->erase($request)->assertSessionHasNoErrors();

        $this->erase($request)->assertSessionHasErrors('request');
        $this->assertSame(1, AuditLog::where('action', 'privacy.erased')->count());

        $claimed = $this->asked($this->customer());
        $claimed->update(['status' => DataRequest::PROCESSING]);
        $this->erase($claimed)->assertSessionHasErrors('request');
    }

    public function test_if_it_fails_half_way_nothing_is_lost_and_it_stays_waiting(): void
    {
        $me = $this->fullMember();
        $request = $this->asked($me);
        // Make a late step of the erase fail, after records have already been deleted.
        DB::statement('create trigger block_anonymise before update of name on users begin select raise(abort, \'boom\'); end');

        $this->withoutExceptionHandling();

        try {
            $this->erase($request);
            $this->fail('the erase should have failed');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertSame(DataRequest::PENDING, $request->fresh()->status);
        $this->assertSame('Meera Iyer', $me->fresh()->name);
        $this->assertSame(1, BodyMeasurement::where('customer_id', $me->id)->count());
        $this->assertSame(1, KycDetail::where('user_id', $me->id)->count());
        Storage::disk('local')->assertExists("kyc/{$me->id}/id.pdf");
        Storage::disk('public')->assertExists("avatars/{$me->id}.jpg");
        Notification::assertNothingSent();
    }

    public function test_the_former_member_gets_one_last_email_and_cannot_sign_in(): void
    {
        $me = $this->fullMember();
        $this->erase($this->asked($me));

        Notification::assertSentTo(new AnonymousNotifiable(), DataErasedNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'meera.iyer@example.com');

        auth()->logout();
        $this->post('/login', ['email' => 'meera.iyer@example.com', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_the_email_address_is_free_to_register_again(): void
    {
        $me = $this->fullMember();
        $this->erase($this->asked($me));

        $this->assertSame(0, DB::table('users')->where('email', 'meera.iyer@example.com')->count());
        $this->assertNotNull(User::factory()->create(['email' => 'meera.iyer@example.com'])->id);
    }

    public function test_an_erased_account_cannot_be_restored(): void
    {
        $me = $this->customer();
        $this->erase($this->asked($me));
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.users.restore', $me->id))->assertForbidden();
        $this->actingAs($this->superAdmin())->patch(route('admin.users.restore', $me->id))->assertForbidden();
        $this->assertSoftDeleted('users', ['id' => $me->id]);
        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'deleted']))->assertSee('Deleted member #'.$me->id)->assertDontSee(route('admin.users.restore', $me->id), false);
    }
}
