<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Admin\RbacTestCase;

class TwoFactorTest extends RbacTestCase
{
    private Google2FA $g2fa;

    private TwoFactorService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->g2fa = app(Google2FA::class);
        $this->service = app(TwoFactorService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Turn two-step login on for a user the way the settings page does. @return array<int, string> recovery codes */
    private function enable(User $user): array
    {
        $secret = $this->service->startSetup($user);

        return $this->service->confirm($user, $this->g2fa->getCurrentOtp($secret));
    }

    /** A valid code that is newer than the last one accepted (real clock; the library ignores Carbon's fake time). */
    private function freshCode(User $user): string
    {
        DB::table('users')->where('id', $user->id)->update(['two_factor_last_timestamp' => null]);

        return $this->g2fa->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    private function password(User $user)
    {
        return $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    }

    // ---- setting it up ------------------------------------------------------

    public function test_a_user_can_set_up_two_step_login_and_gets_recovery_codes_once(): void
    {
        $user = $this->customer();
        $this->actingAs($user);

        $this->get(route('two-factor.show'))->assertOk()->assertSee('Set up two-step login')->assertSee('Off');

        $this->post(route('two-factor.enable'))->assertRedirect(route('two-factor.show'));
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled(), 'not active until a code is confirmed');

        // The QR picture and the typed-in fallback key are both shown.
        $page = $this->get(route('two-factor.show'))->assertOk();
        $page->assertSee('<svg', false)->assertSee(trim(chunk_split($user->two_factor_secret, 4, ' ')));

        // A wrong code is refused and nothing is switched on.
        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        // The right code turns it on and reveals the recovery codes, one time.
        $this->post(route('two-factor.confirm'), ['code' => $this->g2fa->getCurrentOtp($user->two_factor_secret)])
            ->assertRedirect(route('two-factor.show'));
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $first = $this->get(route('two-factor.show'))->assertOk()->assertSee('Save your recovery codes now')->assertSee('8 recovery codes left');
        preg_match('/Save your recovery codes now.*?<\/section>/s', $first->getContent(), $box);
        preg_match_all('/>\s*([a-z0-9]{5}-[a-z0-9]{5})\s*</', $box[0], $matches);
        $this->assertCount(8, array_unique($matches[1]));

        $this->get(route('two-factor.show'))->assertDontSee('Save your recovery codes now'); // gone after one view
    }

    public function test_secrets_are_stored_encrypted_and_recovery_codes_only_as_hashes(): void
    {
        $user = $this->customer();
        $codes = $this->enable($user);
        $raw = DB::table('users')->where('id', $user->id)->first();
        $secret = $user->fresh()->two_factor_secret;

        $this->assertNotSame($secret, $raw->two_factor_secret);
        $this->assertStringNotContainsString($secret, (string) $raw->two_factor_secret);

        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, (string) $raw->two_factor_recovery_codes);
            $this->assertStringNotContainsString(str_replace('-', '', $code), (string) $raw->two_factor_recovery_codes);
        }

        $stored = $user->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $stored);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $stored[0]);

        // Never leaks through serialisation or the audit log.
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
        $this->assertStringNotContainsString($secret, json_encode(AuditLog::all()->toArray()));
    }

    public function test_setup_can_be_restarted_and_cannot_be_hijacked_once_active(): void
    {
        $user = $this->customer();
        $this->actingAs($user);

        $this->post(route('two-factor.enable'));
        $first = $user->fresh()->two_factor_secret;
        $this->post(route('two-factor.enable'));
        $this->assertNotSame($first, $user->fresh()->two_factor_secret, 'restarting makes a new secret');

        $this->enable($user->fresh());
        $secret = $user->fresh()->two_factor_secret;

        // Once confirmed, "set up" again must not swap the secret from under the owner.
        $this->actingAs($user->fresh())->post(route('two-factor.enable'))->assertRedirect();
        $this->assertSame($secret, $user->fresh()->two_factor_secret);
    }

    // ---- signing in ---------------------------------------------------------

    public function test_people_without_two_step_login_sign_in_with_just_a_password(): void
    {
        $user = $this->customer();

        $this->password($user)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_with_two_step_login_the_password_alone_does_not_sign_you_in(): void
    {
        $user = $this->customer();
        $this->enable($user);

        $this->password($user)->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('authenticator app');
    }

    public function test_the_right_code_completes_sign_in(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->password($user);

        $this->post('/two-factor-challenge', ['code' => $this->freshCode($user)])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->get(route('dashboard'))->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'auth.login')->where('user_id', $user->id)->count(), 'signed in is recorded once, after the code');
    }

    public function test_spaces_in_the_code_are_fine_and_junk_is_not(): void
    {
        $user = $this->customer();
        $this->enable($user);

        $this->password($user);
        $this->post('/two-factor-challenge', ['code' => 'abcdef'])->assertSessionHasErrors('code');
        $this->post('/two-factor-challenge', ['code' => '12345'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->freshCode($user);
        $this->post('/two-factor-challenge', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect(route('dashboard'));
    }

    public function test_a_wrong_code_is_refused_and_recorded(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->password($user);

        $this->post('/two-factor-challenge', ['code' => '111111'])->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'auth.2fa_failed')->where('user_id', $user->id)->count());
    }

    public function test_a_code_can_only_be_used_once(): void
    {
        $user = $this->customer();
        $this->enable($user);

        $this->password($user);
        $code = $this->freshCode($user);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect(route('dashboard'));

        // Someone who saw the code over the owner's shoulder cannot reuse it.
        auth()->logout();
        $this->password($user);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_repeated_wrong_codes_lock_the_account_out_of_the_code_step(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->password($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '111111'])->assertSessionHasErrors('code');
        }

        // The 6th attempt, even with the right code, is refused and the half-finished sign-in is dropped.
        $this->post('/two-factor-challenge', ['code' => $this->freshCode($user)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'auth.2fa_locked')->count());

        // Signing in again with the password does not reset the lockout.
        $this->password($user);
        $this->post('/two-factor-challenge', ['code' => $this->freshCode($user)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_step_expires(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->password($user);

        Carbon::setTestNow(now()->addMinutes(11));

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post('/two-factor-challenge', ['code' => $this->freshCode($user)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_code_page_is_closed_to_people_who_have_not_typed_a_password(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_account_deactivated_between_the_steps_cannot_finish(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->password($user);

        $user->update(['is_active' => false]);

        $this->post('/two-factor-challenge', ['code' => $this->freshCode($user)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_inactive_account_is_refused_at_the_password_step_without_a_half_sign_in(): void
    {
        $user = $this->customer(['is_active' => false]);

        $this->password($user)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, AuditLog::where('action', 'auth.login')->count());
    }

    public function test_a_wrong_password_never_reaches_the_code_step(): void
    {
        $user = $this->customer();
        $this->enable($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    // ---- recovery codes -----------------------------------------------------

    public function test_a_recovery_code_signs_you_in_exactly_once(): void
    {
        $user = $this->customer();
        $codes = $this->enable($user);

        $this->password($user);
        $this->post('/two-factor-challenge', ['recovery_code' => strtoupper($codes[0])])  // case does not matter
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(7, $this->service->remainingRecoveryCodes($user->fresh()));
        $this->assertSame(1, AuditLog::where('action', 'auth.2fa_recovery_used')->count());

        auth()->logout();
        $this->password($user);
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();

        // Another code still works.
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[1]])->assertRedirect(route('dashboard'));
    }

    public function test_recovery_codes_can_be_remade_after_confirming_the_password(): void
    {
        $user = $this->customer();
        $old = $this->enable($user);
        $this->actingAs($user);

        $this->post(route('two-factor.recovery-codes'), ['password' => 'wrong'])->assertSessionHasErrorsIn('recovery', 'password');
        $this->assertEmpty(array_diff($this->service->remainingRecoveryCodes($user->fresh()) === 8 ? [] : ['changed'], []));

        $this->post(route('two-factor.recovery-codes'), ['password' => 'password'])->assertRedirect(route('two-factor.show'));
        $this->get(route('two-factor.show'))->assertSee('Save your recovery codes now');

        auth()->logout();
        $this->password($user);
        $this->post('/two-factor-challenge', ['recovery_code' => $old[0]])->assertSessionHasErrors('recovery_code');
    }

    // ---- turning it off -----------------------------------------------------

    public function test_turning_it_off_needs_the_password_and_a_valid_code(): void
    {
        $user = $this->customer();
        $this->enable($user);
        $this->actingAs($user);

        $this->delete(route('two-factor.disable'), ['password' => 'wrong', 'code' => $this->freshCode($user)])
            ->assertSessionHasErrorsIn('disable', 'password');
        $this->delete(route('two-factor.disable'), ['password' => 'password', 'code' => '000000'])
            ->assertSessionHasErrorsIn('disable', 'code');
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $code = $this->freshCode($user);
        $this->actingAs($user->fresh()) // like a real new request: the user is read from the database again
            ->delete(route('two-factor.disable'), ['password' => 'password', 'code' => $code])
            ->assertRedirect(route('two-factor.show'));

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertSame(1, AuditLog::where('action', 'auth.2fa_disabled')->count());

        auth()->logout();
        $this->password($user)->assertRedirect(route('dashboard')); // back to password only
    }

    // ---- gym rule: admins must use it ------------------------------------------

    public function test_when_enforced_admins_must_finish_setup_before_using_the_site(): void
    {
        config(['gym.two_factor.enforce' => true]);
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach (['dashboard', 'admin.users.index', 'admin.memberships.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('two-factor.show'))->assertSessionHas('warning');
        }

        // The way out stays open: setup, profile and signing out.
        $this->get(route('two-factor.show'))->assertOk()->assertSee('Your role requires two-step login');
        $this->get(route('profile.edit'))->assertOk();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_once_set_up_an_enforced_admin_gets_in_and_cannot_turn_it_off(): void
    {
        config(['gym.two_factor.enforce' => true]);
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post(route('two-factor.enable'));
        $this->post(route('two-factor.confirm'), ['code' => $this->g2fa->getCurrentOtp($admin->fresh()->two_factor_secret)]);

        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk();

        $this->delete(route('two-factor.disable'), ['password' => 'password', 'code' => $this->freshCode($admin)])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
        $this->get(route('two-factor.show'))->assertDontSee('Turn off two-step login');
    }

    public function test_the_rule_only_applies_to_the_configured_roles_and_only_when_switched_on(): void
    {
        config(['gym.two_factor.enforce' => true]);

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertOk();
        }

        $this->actingAs($this->superAdmin())->get(route('dashboard'))->assertRedirect(route('two-factor.show'));

        config(['gym.two_factor.enforce' => false]);
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk();
    }

    public function test_enforcement_follows_a_changed_role_list(): void
    {
        config(['gym.two_factor.enforce' => true, 'gym.two_factor.required_roles' => ['trainer']]);

        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('dashboard'))->assertRedirect(route('two-factor.show'));
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk();
    }

    public function test_the_code_step_works_for_an_enforced_admin_end_to_end(): void
    {
        config(['gym.two_factor.enforce' => true]);
        $admin = $this->admin();
        $this->enable($admin);

        $this->password($admin)->assertRedirect(route('two-factor.challenge'));
        $this->post('/two-factor-challenge', ['code' => $this->freshCode($admin)])->assertRedirect(route('dashboard'));
        $this->get(route('admin.users.index'))->assertOk();
    }

    // ---- locked-out people ------------------------------------------------------

    public function test_an_admin_can_reset_someone_elses_two_step_login(): void
    {
        $member = $this->customer();
        $this->enable($member);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.users.show', $member))->assertSee('Reset their two-step login');
        $this->delete(route('admin.users.two-factor.reset', $member))->assertRedirect()->assertSessionHas('success');

        $this->assertFalse($member->fresh()->hasTwoFactorEnabled());
        $log = AuditLog::where('action', 'user.2fa_reset')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($member->id, $log->subject_id);

        auth()->logout();
        $this->password($member)->assertRedirect(route('dashboard'));
    }

    public function test_only_people_who_may_edit_the_user_can_reset_it(): void
    {
        $member = $this->customer();
        $this->enable($member);
        $super = $this->superAdmin();
        $this->enable($super);

        // Trainers and customers have no users.edit permission.
        $this->actingAs($this->userWithRole(RoleName::Trainer))->delete(route('admin.users.two-factor.reset', $member))->assertForbidden();
        $this->actingAs($this->customer())->delete(route('admin.users.two-factor.reset', $member))->assertForbidden();

        // An admin cannot touch a super admin's security.
        $this->actingAs($this->admin())->delete(route('admin.users.two-factor.reset', $super))->assertForbidden();

        $this->assertTrue($member->fresh()->hasTwoFactorEnabled());
        $this->assertTrue($super->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_command_line_fallback_for_a_locked_out_owner(): void
    {
        $owner = $this->superAdmin();
        $this->enable($owner);

        $this->artisan('gym:2fa-reset', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('gym:2fa-reset', ['email' => $owner->email])->assertSuccessful();

        $this->assertFalse($owner->fresh()->hasTwoFactorEnabled());
        $this->assertNull($owner->fresh()->two_factor_secret);
    }

    // ---- the service in isolation --------------------------------------------

    public function test_recovery_code_matching_ignores_dashes_case_and_spaces_but_nothing_else(): void
    {
        $user = $this->customer();
        $codes = $this->enable($user);
        $code = $codes[2];
        $plain = str_replace('-', '', $code);

        $this->assertFalse($this->service->useRecoveryCode($user->fresh(), 'aaaaa-bbbbb'));
        $this->assertFalse($this->service->useRecoveryCode($user->fresh(), substr($plain, 0, 9)));
        $this->assertTrue($this->service->useRecoveryCode($user->fresh(), '  '.strtoupper($plain).' '));
        $this->assertFalse($this->service->useRecoveryCode($user->fresh(), $code), 'already used');
        $this->assertSame(7, $this->service->remainingRecoveryCodes($user->fresh()));
    }

    public function test_codes_are_not_accepted_for_users_without_two_step_login(): void
    {
        $user = $this->customer();

        $this->assertFalse($this->service->verifyCode($user, '123456'));

        // A half-finished setup (secret but not confirmed) is not enforced either.
        $this->service->startSetup($user);
        $this->assertFalse($this->service->verifyCode($user->fresh(), $this->g2fa->getCurrentOtp($user->fresh()->two_factor_secret)));
    }

    public function test_the_qr_code_contains_the_account_and_issuer(): void
    {
        config(['gym.two_factor.issuer' => 'FitPulse Gym']);
        $user = $this->customer(['email' => 'qr@example.com']);
        $secret = $this->service->startSetup($user);

        $url = $this->service->otpAuthUrl($user, $secret);

        $this->assertStringStartsWith('otpauth://totp/', $url);
        $this->assertStringContainsString('qr%40example.com', $url);
        $this->assertStringContainsString('FitPulse%20Gym', $url);
        $this->assertStringContainsString($secret, $url);
        $this->assertStringStartsWith('<?xml', $this->service->qrSvg($user, $secret));
    }

    public function test_settings_pages_need_a_login(): void
    {
        $this->get(route('two-factor.show'))->assertRedirect(route('login'));
        $this->post(route('two-factor.enable'))->assertRedirect(route('login'));
        $this->delete(route('two-factor.disable'))->assertRedirect(route('login'));
    }
}
