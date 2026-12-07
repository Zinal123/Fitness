<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\KycDetail;
use App\Models\User;
use App\Services\ExerciseSuggester;
use App\Services\KycDetailsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The sign-up details (ID proof, photo, signature, emergency contact, married status, biometric consent) and multi-select goals (C3). */
class KycDetailsTest extends RbacTestCase
{
    /** A real 1x1 PNG, the way the signature pad sends it. */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(KycDetail::DISK);
        Storage::fake('public');
    }

    private function waiting(array $overrides = []): User
    {
        return $this->customer($overrides + ['kyc_status' => 'pending', 'kyc_submitted_at' => now()]);
    }

    /** @return array<string, mixed> a complete, valid form */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'id_type' => 'aadhaar',
            'id_proof' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'photo' => UploadedFile::fake()->image('me.jpg', 200, 200),
            'signature' => self::PNG,
            'emergency_contact_name' => 'Rita Sharma',
            'emergency_contact_phone' => '9876543210',
            'marital_status' => 'single',
            'biometric_consent' => '1',
        ], $overrides);
    }

    private function save(User $member, array $overrides = [])
    {
        return $this->actingAs($member)->post(route('kyc.details'), $this->form($overrides));
    }

    private function completeMember(): User
    {
        $member = $this->waiting();
        $this->save($member)->assertSessionHasNoErrors();

        return $member->fresh();
    }

    // ---- the form ---------------------------------------------------------------------------------

    public function test_a_waiting_member_sees_the_details_form_and_what_is_missing(): void
    {
        $this->actingAs($this->waiting())->get(route('kyc.status'))
            ->assertOk()
            ->assertSee('Your sign-up details')
            ->assertSee('name="id_proof"', false)
            ->assertSee('capture="user"', false)
            ->assertSee('signature-pad', false)
            ->assertSee('Still missing: ID type, ID proof, photo, signature');
    }

    public function test_the_details_are_saved_with_the_files_on_the_private_disk(): void
    {
        $member = $this->waiting();

        $this->save($member)->assertRedirect(route('kyc.status'))->assertSessionHasNoErrors();

        $detail = $member->fresh()->kycDetail;
        $this->assertSame('aadhaar', $detail->id_type);
        $this->assertSame('Rita Sharma', $detail->emergency_contact_name);
        $this->assertSame('9876543210', $detail->emergency_contact_phone);
        $this->assertSame('single', $detail->marital_status);
        $this->assertTrue($detail->biometric_consent);
        $this->assertNotNull($detail->biometric_consented_at);
        $this->assertTrue($detail->isComplete());

        foreach (['id_proof_path', 'photo_path', 'signature_path'] as $column) {
            $this->assertStringStartsWith('kyc/'.$member->id.'/', $detail->{$column});
            Storage::disk(KycDetail::DISK)->assertExists($detail->{$column});
        }

        $this->assertStringEndsWith('.png', $detail->signature_path);
        $this->assertStringStartsWith("\x89PNG", Storage::disk(KycDetail::DISK)->get($detail->signature_path));
        $this->assertSame([], Storage::disk('public')->allFiles(), 'nothing may land on the public disk');
    }

    public function test_a_member_who_is_already_approved_cannot_use_the_details_form(): void
    {
        $this->actingAs($this->customer())->post(route('kyc.details'), $this->form())->assertForbidden();
        $this->assertSame(0, KycDetail::count());
    }

    public function test_the_details_form_needs_a_login(): void
    {
        $this->post(route('kyc.details'), $this->form())->assertRedirect(route('login'));
    }

    // ---- validation ------------------------------------------------------------------------------------

    public function test_every_field_is_required_the_first_time(): void
    {
        $this->actingAs($this->waiting())->post(route('kyc.details'), [])
            ->assertSessionHasErrors(['id_type', 'id_proof', 'photo', 'signature', 'emergency_contact_name', 'emergency_contact_phone', 'marital_status', 'biometric_consent']);
    }

    public function test_bad_values_are_refused(): void
    {
        $member = $this->waiting();

        $this->save($member, ['id_type' => 'library_card'])->assertSessionHasErrors('id_type');
        $this->save($member, ['id_proof' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('id_proof');
        $this->save($member, ['id_proof' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')])->assertSessionHasErrors('id_proof');
        $this->save($member, ['photo' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->save($member, ['emergency_contact_phone' => 'call me maybe'])->assertSessionHasErrors('emergency_contact_phone');
        $this->save($member, ['marital_status' => 'it is complicated'])->assertSessionHasErrors('marital_status');
        $this->save($member, ['biometric_consent' => '0'])->assertSessionHasErrors('biometric_consent');
        $this->save($member, ['biometric_consent' => null])->assertSessionHasErrors('biometric_consent');

        $this->assertSame(0, KycDetail::count());
        $this->assertSame([], Storage::disk(KycDetail::DISK)->allFiles());
    }

    public function test_the_signature_must_be_a_real_png_of_sensible_size(): void
    {
        $member = $this->waiting();

        $this->save($member, ['signature' => 'not a picture'])->assertSessionHasErrors('signature');
        $this->save($member, ['signature' => 'data:image/png;base64,'.base64_encode('<script>alert(1)</script>')])->assertSessionHasErrors('signature');
        $this->save($member, ['signature' => 'data:image/svg+xml;base64,'.base64_encode('<svg/>')])->assertSessionHasErrors('signature');
        $this->save($member, ['signature' => 'data:image/png;base64,!!!not-base64!!!'])->assertSessionHasErrors('signature');
        $this->save($member, ['signature' => 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".str_repeat('x', KycDetailsService::SIGNATURE_MAX_BYTES))])->assertSessionHasErrors('signature');

        $this->assertSame(0, KycDetail::count());
    }

    // ---- saving again ------------------------------------------------------------------------------------

    public function test_saving_again_without_files_keeps_the_saved_ones(): void
    {
        $member = $this->completeMember();
        $before = $member->kycDetail;

        $this->actingAs($member)->post(route('kyc.details'), $this->form([
            'id_proof' => null, 'photo' => null, 'signature' => '', 'emergency_contact_name' => 'Rita S.',
        ]))->assertSessionHasNoErrors();

        $after = $member->fresh()->kycDetail;
        $this->assertSame('Rita S.', $after->emergency_contact_name);
        $this->assertSame($before->id_proof_path, $after->id_proof_path);
        $this->assertSame($before->photo_path, $after->photo_path);
        $this->assertSame($before->signature_path, $after->signature_path);
        $this->assertSame(1, KycDetail::count());
    }

    public function test_replacing_a_file_deletes_the_old_one(): void
    {
        $member = $this->completeMember();
        $old = $member->kycDetail->photo_path;

        $this->save($member, ['photo' => UploadedFile::fake()->image('new.png', 200, 200)])->assertSessionHasNoErrors();

        $new = $member->fresh()->kycDetail->photo_path;
        $this->assertNotSame($old, $new);
        Storage::disk(KycDetail::DISK)->assertMissing($old);
        Storage::disk(KycDetail::DISK)->assertExists($new);
    }

    public function test_the_consent_time_is_kept_when_the_details_are_saved_again(): void
    {
        $member = $this->completeMember();
        $first = $member->kycDetail->biometric_consented_at;

        $this->travel(2)->days();
        $this->save($member, ['id_proof' => null, 'photo' => null, 'signature' => ''])->assertSessionHasNoErrors();

        $this->assertEquals($first, $member->fresh()->kycDetail->biometric_consented_at);
    }

    // ---- approval needs the details ------------------------------------------------------------------------

    public function test_staff_cannot_approve_a_member_who_has_not_given_their_details(): void
    {
        $member = $this->waiting();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))
            ->assertSessionHasErrors('kyc');

        $this->assertSame('pending', $member->fresh()->kyc_status);
    }

    public function test_the_error_names_what_is_missing(): void
    {
        $member = $this->waiting();
        $this->actingAs($member)->post(route('kyc.details'), $this->form(['signature' => '', 'photo' => null]))->assertSessionHasErrors();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))
            ->assertSessionHasErrors(['kyc' => 'The member has not finished their sign-up details yet. Missing: ID type, ID proof, photo, signature, emergency contact name, emergency contact number, married status, biometric consent.']);
    }

    public function test_staff_approve_a_member_whose_details_are_complete(): void
    {
        $member = $this->completeMember();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))->assertSessionHasNoErrors();

        $this->assertSame('approved', $member->fresh()->kyc_status);
    }

    public function test_the_gym_can_approve_without_the_details(): void
    {
        config(['gym.kyc.documents_required' => false]);
        $member = $this->waiting();

        $this->actingAs($this->admin())->post(route('admin.users.kyc.approve', $member))->assertSessionHasNoErrors();

        $this->assertSame('approved', $member->fresh()->kyc_status);
    }

    public function test_a_rejected_member_cannot_send_it_again_before_finishing_the_details(): void
    {
        $member = $this->customer(['kyc_status' => 'rejected', 'kyc_rejection_reason' => 'Photo is blurry']);

        $this->actingAs($member)->post(route('kyc.resubmit'))->assertSessionHasErrors('kyc');
        $this->assertSame('rejected', $member->fresh()->kyc_status);

        $this->save($member)->assertSessionHasNoErrors();
        $this->actingAs($member->fresh())->post(route('kyc.resubmit'))->assertSessionHasNoErrors();
        $this->assertSame('pending', $member->fresh()->kyc_status);
    }

    public function test_a_rejected_member_can_fix_the_details(): void
    {
        $member = $this->customer(['kyc_status' => 'rejected', 'kyc_rejection_reason' => 'Photo is blurry']);

        $this->save($member)->assertRedirect(route('kyc.status'))->assertSessionHasNoErrors();
        $this->assertTrue($member->fresh()->kycDetail->isComplete());
    }

    // ---- staff open the files ----------------------------------------------------------------------------------

    public function test_staff_open_the_files_through_a_checked_link_and_it_is_logged(): void
    {
        $member = $this->completeMember();
        $admin = $this->admin();

        foreach (['id', 'photo', 'signature'] as $kind) {
            $response = $this->actingAs($admin)->get(route('admin.users.kyc.file', [$member, $kind]));
            $response->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.file_viewed', 'subject_id' => $member->id, 'user_id' => $admin->id]);
    }

    public function test_only_people_who_may_review_sign_ups_can_open_the_files(): void
    {
        $member = $this->completeMember();
        $trainer = $this->userWithRole(RoleName::Trainer);

        auth()->logout();
        $this->get(route('admin.users.kyc.file', [$member, 'id']))->assertRedirect(route('login'));
        $this->actingAs($trainer)->get(route('admin.users.kyc.file', [$member, 'id']))->assertForbidden();
        // The member cannot reach it either, not even their own.
        $this->actingAs($this->customer())->get(route('admin.users.kyc.file', [$member, 'id']))->assertForbidden();

        $trainer->givePermissionTo('kyc.view');
        $this->actingAs($trainer)->get(route('admin.users.kyc.file', [$member, 'id']))->assertOk();
    }

    public function test_files_of_staff_accounts_cannot_be_opened_this_way(): void
    {
        $staff = $this->admin();
        KycDetail::create(['user_id' => $staff->id, 'id_proof_path' => 'kyc/'.$staff->id.'/x.pdf']);
        Storage::disk(KycDetail::DISK)->put('kyc/'.$staff->id.'/x.pdf', 'x');

        $this->actingAs($this->superAdmin())->get(route('admin.users.kyc.file', [$staff, 'id']))->assertForbidden();
    }

    public function test_a_missing_file_or_an_unknown_kind_is_not_found(): void
    {
        $member = $this->waiting();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.users.kyc.file', [$member, 'id']))->assertNotFound();
        $this->actingAs($admin)->get('/admin/users/'.$member->id.'/kyc/files/passwd')->assertNotFound();
        $this->actingAs($admin)->get('/admin/users/'.$member->id.'/kyc/files/..%2F..%2F.env')->assertNotFound();
    }

    public function test_a_path_saved_in_the_database_that_has_no_file_is_not_found(): void
    {
        $member = $this->waiting();
        KycDetail::create(['user_id' => $member->id, 'id_proof_path' => 'kyc/'.$member->id.'/gone.pdf']);

        $this->actingAs($this->admin())->get(route('admin.users.kyc.file', [$member, 'id']))->assertNotFound();
    }

    // ---- what staff see ---------------------------------------------------------------------------------------

    public function test_the_member_page_shows_the_details_and_links_to_the_files(): void
    {
        $member = $this->completeMember();

        $this->actingAs($this->admin())->get(route('admin.users.show', $member))
            ->assertOk()
            ->assertSee('Aadhaar card')
            ->assertSee('Rita Sharma')
            ->assertSee('9876543210')
            ->assertSee('Single')
            ->assertSee(route('admin.users.kyc.file', [$member, 'id']), false)
            ->assertSee(route('admin.users.kyc.file', [$member, 'photo']), false)
            ->assertSee(route('admin.users.kyc.file', [$member, 'signature']), false)
            ->assertDontSee('Still missing');
    }

    public function test_the_member_page_says_when_nothing_was_filled_in(): void
    {
        $this->actingAs($this->admin())->get(route('admin.users.show', $this->waiting()))
            ->assertOk()->assertSee('has not filled in their sign-up details yet');
    }

    public function test_the_queue_shows_whether_the_details_are_complete(): void
    {
        $complete = $this->completeMember();
        $partial = $this->waiting(['name' => 'Partial Pia']);
        KycDetail::create(['user_id' => $partial->id, 'id_type' => 'pan']);
        $this->waiting(['name' => 'Nothing Nia']);

        $this->actingAs($this->admin())->get(route('admin.kyc.index'))
            ->assertOk()->assertSee('Complete')->assertSee('Incomplete')->assertSee('Not started');
    }

    public function test_changes_to_the_details_are_logged_without_their_values(): void
    {
        $member = $this->completeMember();

        $this->assertDatabaseMissing('audit_logs', ['description' => 'Rita Sharma']);
        $log = \App\Models\AuditLog::where('subject_type', (new KycDetail)->getMorphClass())->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('9876543210', json_encode($log->changes).$log->description);
    }

    // ---- goals: pick several --------------------------------------------------------------------------------------

    private function putProfile(User $member, array $goalFields)
    {
        return $this->actingAs($member)->put(route('my-fitness.update'), $goalFields + ['experience' => 'beginner']);
    }

    public function test_a_member_picks_several_goals_and_the_first_is_the_main_one(): void
    {
        $member = $this->customer();

        $this->putProfile($member, ['goals' => ['', 'muscle_gain', 'fat_loss']])->assertSessionHasNoErrors();

        $profile = $member->fresh()->fitnessProfile;
        $this->assertSame(['muscle_gain', 'fat_loss'], $profile->goals);
        $this->assertSame('muscle_gain', $profile->goal);
        $this->assertSame('Build muscle, Lose fat', $profile->goal_label);
    }

    public function test_the_old_single_goal_field_still_works(): void
    {
        $member = $this->customer();

        $this->putProfile($member, ['goal' => 'strength'])->assertSessionHasNoErrors();

        $profile = $member->fresh()->fitnessProfile;
        $this->assertSame(['strength'], $profile->goals);
        $this->assertSame('strength', $profile->goal);
    }

    public function test_unticking_every_goal_clears_them(): void
    {
        $member = $this->customer();
        $this->putProfile($member, ['goals' => ['strength']])->assertSessionHasNoErrors();

        $this->putProfile($member, ['goals' => ['']])->assertSessionHasNoErrors();

        $profile = $member->fresh()->fitnessProfile;
        $this->assertSame([], $profile->goals);
        $this->assertNull($profile->goal);
        $this->assertNull($profile->goal_label);
    }

    public function test_an_unknown_goal_or_a_duplicate_is_handled(): void
    {
        $member = $this->customer();

        $this->putProfile($member, ['goals' => ['fat_loss', 'world_domination']])->assertSessionHasErrors('goals.1');
        $this->putProfile($member, ['goals' => ['fat_loss', 'fat_loss']])->assertSessionHasNoErrors();

        $this->assertSame(['fat_loss'], $member->fresh()->fitnessProfile->goals);
    }

    public function test_the_profile_form_shows_a_checkbox_per_goal_with_the_saved_ones_ticked(): void
    {
        $member = $this->customer();
        $this->putProfile($member, ['goals' => ['endurance', 'flexibility']]);

        $html = $this->actingAs($member->fresh())->get(route('my-fitness'))->assertOk()->getContent();

        $this->assertSame(count(FitnessProfile::GOALS) + 1, substr_count($html, 'name="goals[]"'), 'one box per goal and the hidden "none" field');
        $this->assertMatchesRegularExpression('/value="endurance"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="flexibility"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="strength"\s+checked/', $html);
    }

    public function test_a_trainer_can_set_several_goals_for_a_client(): void
    {
        $trainer = $this->userWithRole(RoleName::Trainer);
        $client = $this->customer(['trainer_id' => $trainer->id]);

        $this->actingAs($trainer)->put(route('admin.schedules.profile.update', $client), ['goals' => ['fat_loss', 'endurance'], 'experience' => 'beginner'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['fat_loss', 'endurance'], $client->fresh()->fitnessProfile->goals);
    }

    public function test_goals_saved_before_this_existed_still_read_as_a_goal(): void
    {
        $member = $this->customer();
        $profile = new FitnessProfile(['user_id' => $member->id, 'goal' => 'strength']);

        $this->assertSame(['strength'], $profile->goalList());
        $this->assertSame('Get stronger', $profile->goal_label);
    }

    public function test_an_exercise_that_fits_two_goals_is_suggested_before_one_that_fits_one(): void
    {
        $member = $this->customer();
        $member->fitnessProfile()->create(['goals' => ['fat_loss', 'endurance'], 'goal' => 'fat_loss', 'experience' => 'beginner']);

        $one = Exercise::factory()->create(['name' => 'Aaa One Goal', 'goals' => ['fat_loss'], 'difficulty' => 'beginner', 'intensity' => 'low']);
        $two = Exercise::factory()->create(['name' => 'Zzz Two Goals', 'goals' => ['fat_loss', 'endurance'], 'difficulty' => 'beginner', 'intensity' => 'low']);

        $names = app(ExerciseSuggester::class)->suggest($member->fresh())->pluck('exercise.name')->all();

        $this->assertLessThan(array_search('Aaa One Goal', $names), array_search('Zzz Two Goals', $names));
        $row = app(ExerciseSuggester::class)->suggest($member->fresh())->firstWhere('exercise.id', $two->id);
        $this->assertStringContainsString('goals: lose fat, improve stamina', implode(' ', $row['reasons']));
    }
}
