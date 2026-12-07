<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Admin\RbacTestCase;

class HardeningTest extends RbacTestCase
{
    private const STRONG = 'Str0ng-Passw0rd!';

    private function register(array $overrides = [])
    {
        return $this->post('/register', $overrides + [
            'name' => 'New Person', 'email' => 'new@example.com',
            'password' => self::STRONG, 'password_confirmation' => self::STRONG,
        ]);
    }

    // ---- email verification ----------------------------------------------

    public function test_sign_up_sends_a_verification_email_and_blocks_the_portal_until_verified(): void
    {
        Notification::fake();

        $this->register()->assertRedirect(route('dashboard'));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);

        foreach (['dashboard', 'my-schedule', 'my-membership', 'my-fitness', 'my-attendance'] as $route) {
            $this->get(route($route))->assertRedirect(route('verification.notice'));
        }

        // The "please verify" page and the profile (to fix a typo in the address) stay reachable.
        $this->get(route('verification.notice'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_following_the_emailed_link_unlocks_the_portal(): void
    {
        $this->register();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link)->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // Verified, but the gym still has to approve the sign-up.
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('kyc.status'));
        $user->forceFill(['kyc_status' => 'approved'])->save();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_a_tampered_or_someone_elses_link_does_not_verify(): void
    {
        $this->register();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        // Wrong hash.
        $bad = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('other@example.com')]);
        $this->get($bad)->assertForbidden();

        // Unsigned.
        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)], false))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_admin_created_users_are_verified_and_can_use_the_site_straight_away(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), [
            'name' => 'Desk Created', 'email' => 'desk@example.com', 'is_active' => 1,
            'password' => self::STRONG, 'password_confirmation' => self::STRONG,
            'roles' => [Role::findByName('customer')->id],
        ])->assertSessionHasNoErrors();

        $created = User::where('email', 'desk@example.com')->firstOrFail();
        $this->assertTrue($created->hasVerifiedEmail());

        auth()->logout();
        $this->post('/login', ['email' => 'desk@example.com', 'password' => self::STRONG])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_changing_your_email_requires_verifying_the_new_one(): void
    {
        Notification::fake();
        $user = $this->customer();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => 'changed@example.com'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('changed@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_changing_other_details_keeps_the_email_verified(): void
    {
        Notification::fake();
        $user = $this->customer();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'New Name', 'email' => $user->email])->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_the_upgrade_migration_verifies_accounts_that_already_existed(): void
    {
        $old = User::factory()->unverified()->create();
        $verifiedAt = now()->subDays(3)->startOfSecond();
        $already = User::factory()->create(['email_verified_at' => $verifiedAt]);

        (require database_path('migrations/2026_10_11_100000_mark_existing_users_as_verified.php'))->up();

        $this->assertTrue($old->fresh()->hasVerifiedEmail());
        $this->assertEquals($verifiedAt->timestamp, $already->fresh()->email_verified_at->timestamp, 'existing verification dates are not overwritten');
    }

    // ---- passwords ---------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1defg'],
            'no capital letter' => ['abcdefghij1'],
            'no small letter' => ['ABCDEFGHIJ1'],
            'no number' => ['Abcdefghijk'],
            'the old default' => ['password'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_weak_passwords_are_rejected_at_sign_up(string $password): void
    {
        $this->register(['password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_weak_passwords_are_rejected_for_admin_created_users_and_password_changes(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Weak', 'email' => 'weak@example.com', 'is_active' => 1,
            'password' => 'weakpass', 'password_confirmation' => 'weakpass', 'roles' => [Role::findByName('customer')->id],
        ])->assertSessionHasErrors('password');

        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'short1A', 'password_confirmation' => 'short1A'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_a_strong_password_is_accepted(): void
    {
        $this->register()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
    }

    // ---- Laravel 10 email-rule weakness (CVE-2026-48019) ---------------------------

    /** @return array<string, array{string}> */
    public static function injectedEmails(): array
    {
        return [
            'line feed header' => ["victim@example.com\nBcc: attacker@evil.example"],
            'carriage return + line feed' => ["victim@example.com\r\nBcc: attacker@evil.example"],
            'lone carriage return' => ["victim@example.com\rBcc: attacker@evil.example"],
            'null byte' => ["victim@example.com\0.evil.example"],
            'tab' => ["victim@example.com\tx"],
        ];
    }

    #[DataProvider('injectedEmails')]
    public function test_emails_containing_line_breaks_or_control_characters_are_refused(string $email): void
    {
        // Sign-up
        $this->register(['email' => $email])->assertSessionHasErrors('email');
        $this->assertSame(0, User::count());

        // Password-reset requests and sign-in
        Notification::fake();
        $this->post('/forgot-password', ['email' => $email])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_forms_and_profile_updates_refuse_them_too(): void
    {
        $bad = "victim@example.com\r\nBcc: attacker@evil.example";
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Injected', 'email' => $bad, 'is_active' => 1,
            'password' => self::STRONG, 'password_confirmation' => self::STRONG, 'roles' => [Role::findByName('customer')->id],
        ])->assertSessionHasErrors('email');

        $this->patch(route('profile.update'), ['name' => $admin->name, 'email' => $bad])->assertSessionHasErrors('email');
        $this->assertSame($admin->email, $admin->fresh()->email);
    }

    public function test_normal_emails_are_unaffected(): void
    {
        $this->register(['email' => 'normal.person+tag@example.co.in'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'normal.person+tag@example.co.in']);
    }

    // ---- abuse limits ------------------------------------------------------

    public function test_sign_up_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->register(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        }

        $this->register(['email' => 'valid@example.com'])->assertStatus(429);
        $this->assertDatabaseMissing('users', ['email' => 'valid@example.com']);
    }

    public function test_password_reset_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        }

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);
    }

    public function test_login_is_rate_limited_per_account_and_address(): void
    {
        $user = $this->customer();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }

        // Even the right password is refused while locked out.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
