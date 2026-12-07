<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\MembershipPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\RbacTestCase;

class ProductionReadinessTest extends RbacTestCase
{
    private function production(): void
    {
        $this->app['env'] = 'production';
    }

    /** Run a seeder class directly (the db:seed command itself asks for confirmation when the environment is production). */
    private function runSeeder(string $class): void
    {
        $seeder = new $class();
        $seeder->setContainer($this->app);
        $seeder->run();
    }

    /** Settings under which a production install passes every blocking check. */
    private function goodProductionSettings(): void
    {
        $this->production();
        config([
            'app.debug' => false,
            'app.url' => 'https://gym.example',
            'app.force_https' => true,
            'session.secure' => true,
            'app.timezone' => 'Asia/Kolkata',
            'mail.default' => 'smtp',
            'backup.backup.password' => 'a-long-random-archive-password',
            'backup.backup.destination.disks' => ['local', 's3'],
            'gym.two_factor.enforce' => true,
        ]);
    }

    // ---- security headers ----------------------------------------------------

    public function test_every_response_carries_the_standard_protective_headers(): void
    {
        foreach (['/', '/login', '/register', '/up'] as $url) {
            $response = $this->get($url);

            $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'), $url);
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $url);
            $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'), $url);
            $this->assertSame('same-origin-allow-popups', $response->headers->get('Cross-Origin-Opener-Policy'), $url);
            $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'), $url);
        }
    }

    public function test_pages_for_signed_in_people_are_never_cached_by_the_browser(): void
    {
        $this->assertStringNotContainsString('no-store', (string) $this->get('/')->headers->get('Cache-Control'), 'the public landing page can be cached');

        $this->actingAs($this->customer());
        $this->assertStringContainsString('no-store', $this->get(route('dashboard'))->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $this->get(route('profile.edit'))->headers->get('Cache-Control'));
    }

    public function test_hsts_is_sent_only_over_https_and_only_when_enforced(): void
    {
        config(['app.force_https' => true]);
        $this->assertNull($this->get('http://localhost/')->headers->get('Strict-Transport-Security'), 'never over plain http');
        $this->assertStringContainsString('max-age=31536000', $this->get('https://localhost/')->headers->get('Strict-Transport-Security'));

        config(['app.force_https' => false]);
        $this->assertNull($this->get('https://localhost/')->headers->get('Strict-Transport-Security'), 'off unless the gym turned HTTPS enforcement on');
    }

    // ---- health check ----------------------------------------------------------

    public function test_the_health_check_answers_ok_and_reveals_nothing_else(): void
    {
        $this->get('/up')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_the_health_check_reports_a_dead_database_as_503(): void
    {
        // A fake database manager that fails, handed straight to the controller (the real test database is untouched).
        $broken = \Mockery::mock(\Illuminate\Database\DatabaseManager::class);
        $broken->shouldReceive('select')->once()->andThrow(new \RuntimeException('SQLSTATE[HY000] [2002] Connection refused: secret-host'));

        $response = (new \App\Http\Controllers\HealthController())($broken);

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame(['status' => 'unavailable'], $response->getData(true), 'no error details leak to the public');
    }

    // ---- reverse proxies ----------------------------------------------------------

    public function test_forwarded_addresses_are_ignored_unless_the_proxy_is_trusted(): void
    {
        // Without TRUSTED_PROXIES, a visitor cannot pretend to be someone else by sending a header.
        config(['app.trusted_proxies' => null]);
        $this->withHeaders(['X-Forwarded-For' => '203.0.113.7'])->post('/login', ['email' => 'a@example.com', 'password' => 'x']);
        $this->assertSame('127.0.0.1', AuditLog::where('action', 'auth.login_failed')->latest('id')->value('ip_address'));
    }

    public function test_behind_a_trusted_proxy_the_real_visitor_address_is_used(): void
    {
        config(['app.trusted_proxies' => '*']);
        $this->withHeaders(['X-Forwarded-For' => '203.0.113.7'])->post('/login', ['email' => 'a@example.com', 'password' => 'x']);
        $this->assertSame('203.0.113.7', AuditLog::where('action', 'auth.login_failed')->latest('id')->value('ip_address'));

        config(['app.trusted_proxies' => '10.0.0.1, 10.0.0.2']);
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.9'])->post('/login', ['email' => 'b@example.com', 'password' => 'x']);
        $this->assertSame('127.0.0.1', AuditLog::where('action', 'auth.login_failed')->latest('id')->value('ip_address'), 'only the listed proxies are believed');
    }

    // ---- first owner -----------------------------------------------------------------

    public function test_the_first_owner_can_be_created_from_the_command_line(): void
    {
        $this->artisan('gym:create-admin')
            ->expectsQuestion('Full name', 'Gym Owner')
            ->expectsQuestion('Email address', 'Owner@Example.com')
            ->expectsQuestion('Password (hidden, at least 10 characters with upper and lower case letters and a number)', 'Str0ng-Passw0rd!')
            ->expectsQuestion('Repeat the password', 'Str0ng-Passw0rd!')
            ->expectsOutputToContain('Super admin owner@example.com created')
            ->assertSuccessful();

        $owner = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($owner->isSuperAdmin());
        $this->assertTrue($owner->is_active);
        $this->assertTrue($owner->hasVerifiedEmail());
        $this->assertTrue(\Hash::check('Str0ng-Passw0rd!', $owner->password));
        $this->assertNotSame('Str0ng-Passw0rd!', $owner->password);

        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'Str0ng-Passw0rd!'])->assertRedirect(route('dashboard'));
    }

    public function test_creating_an_owner_refuses_weak_passwords_mismatches_and_duplicates(): void
    {
        $existing = $this->admin();

        $this->artisan('gym:create-admin', ['--name' => 'X', '--email' => 'x@example.com'])
            ->expectsQuestion('Password (hidden, at least 10 characters with upper and lower case letters and a number)', 'weak')
            ->expectsQuestion('Repeat the password', 'weak')
            ->assertFailed();

        $this->artisan('gym:create-admin', ['--name' => 'X', '--email' => 'x@example.com'])
            ->expectsQuestion('Password (hidden, at least 10 characters with upper and lower case letters and a number)', 'Str0ng-Passw0rd!')
            ->expectsQuestion('Repeat the password', 'Different-Passw0rd!')
            ->assertFailed();

        $this->artisan('gym:create-admin', ['--name' => 'X', '--email' => $existing->email])
            ->expectsQuestion('Password (hidden, at least 10 characters with upper and lower case letters and a number)', 'Str0ng-Passw0rd!')
            ->expectsQuestion('Repeat the password', 'Str0ng-Passw0rd!')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    // ---- production seeding ------------------------------------------------------------

    public function test_production_seeding_creates_no_demo_accounts_prices_or_visits(): void
    {
        $this->production();

        $this->runSeeder(DatabaseSeeder::class);

        $this->assertSame(0, User::count(), 'no demo users');
        $this->assertSame(0, MembershipPlan::count(), 'no placeholder prices');
        $this->assertSame(0, \App\Models\Attendance::count());
        $this->assertGreaterThan(0, Exercise::count(), 'the exercise library is still installed');
        $this->assertTrue(\Spatie\Permission\Models\Role::where('name', 'trainer')->exists(), 'roles and permissions are installed');
    }

    public function test_the_demo_seeders_refuse_to_run_in_production_even_when_asked_directly(): void
    {
        $this->production();

        foreach (['UserSeeder', 'MembershipPlanSeeder', 'AttendanceSeeder'] as $seeder) {
            $this->runSeeder("Database\\Seeders\\{$seeder}");
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, MembershipPlan::count());
    }

    public function test_development_seeding_still_creates_the_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'customer@gym.test']);
        $this->assertGreaterThan(0, MembershipPlan::count());
    }

    // ---- the go-live checklist -----------------------------------------------------------

    public function test_the_checklist_passes_for_a_properly_configured_production_install(): void
    {
        $this->goodProductionSettings();
        $owner = $this->superAdmin();
        $owner->update(['password' => 'A-Unique-Passw0rd!']);

        [$exit, $output] = $this->preflight();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Go-live checklist (production)', $output);
        $this->assertStringContainsString('Ready.', $output);
        $this->assertStringNotContainsString('FAIL', $output);
    }

    public function test_the_checklist_blocks_a_production_install_with_debug_on_demo_accounts_and_no_mail(): void
    {
        $this->goodProductionSettings();
        config(['app.debug' => true, 'mail.default' => 'log', 'app.url' => 'http://gym.example', 'backup.backup.password' => null]);
        User::factory()->create(['email' => 'admin@gym.test'])->assignRole('admin');

        [$exit, $output] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('APP_DEBUG=true', $output);
        $this->assertStringContainsString('demo account', $output);
        $this->assertStringContainsString('MAIL_MAILER=log', $output);
        $this->assertStringContainsString('BACKUP_ARCHIVE_PASSWORD', $output);
        $this->assertGreaterThanOrEqual(5, substr_count($output, '  FAIL '));
        $this->assertStringContainsString('Not ready', $output);
    }

    public function test_the_checklist_catches_staff_still_using_the_seed_password(): void
    {
        $this->goodProductionSettings();
        $this->superAdmin(); // factory password is "password", the same as the seed password

        [$exit, $output] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('still use the seed password', $output);
    }

    public function test_the_checklist_needs_an_owner_account(): void
    {
        $this->goodProductionSettings();

        [$exit, $output] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('0 super admin(s)', $output);
    }

    public function test_on_a_development_machine_the_same_problems_are_only_warnings(): void
    {
        config(['app.debug' => true, 'mail.default' => 'log']);
        $this->superAdmin();

        [$exit, $output] = $this->preflight();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('development machine', $output);
        $this->assertStringContainsString('  WARN ', $output);
        $this->assertStringNotContainsString('  FAIL ', $output);
    }

    public function test_strict_mode_turns_warnings_into_failures(): void
    {
        config(['app.debug' => true]);
        $this->superAdmin();

        [$exit] = $this->preflight(['--strict' => true]);

        $this->assertSame(1, $exit);
    }

    /** @return array{0: int, 1: string} exit code and everything the command printed */
    private function preflight(array $options = []): array
    {
        // Laravel's test harness intercepts command output unless told not to (needed to read it back as text).
        $this->withoutMockingConsoleOutput();

        $exit = \Illuminate\Support\Facades\Artisan::call('gym:preflight', $options);

        return [$exit, \Illuminate\Support\Facades\Artisan::output()];
    }

    // ---- backups ----------------------------------------------------------------------------

    public function test_backups_are_scheduled_nightly_with_cleanup_and_a_freshness_check(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->implode("\n");

        foreach (['backup:run', 'backup:clean', 'backup:monitor', 'audit:prune'] as $command) {
            $this->assertStringContainsString($command, $commands);
        }

        $run = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:run'));
        $this->assertSame('30 1 * * *', $run->expression, 'every night at 01:30');
    }

    public function test_the_backup_covers_what_only_exists_on_the_server_and_not_the_code(): void
    {
        $include = config('backup.backup.source.files.include');

        $this->assertContains(base_path('.env'), $include, 'the key needed to read encrypted data');
        $this->assertContains(storage_path('app/public'), $include, 'member photos');
        $this->assertNotContains(base_path(), $include, 'not the whole project: the code lives in version control');
        $this->assertContains(base_path('vendor'), config('backup.backup.source.files.exclude'));
    }

    public function test_backup_settings_are_safe_by_default(): void
    {
        $this->assertSame('default', config('backup.backup.encryption'), 'AES-256 when a password is set');
        $this->assertSame(['local'], config('backup.backup.destination.disks'));
        $this->assertTrue(config('database.connections.mysql.dump.use_single_transaction'), 'consistent snapshot without locking the site');

        // No notification channel is used until an address is configured, so nothing tries to send mail.
        foreach (config('backup.notifications.notifications') as $notification => $channels) {
            $this->assertSame([], $channels, class_basename($notification));
        }

        // The package insists on a syntactically valid address even when unused.
        $this->assertTrue((bool) filter_var(config('backup.notifications.mail.to'), FILTER_VALIDATE_EMAIL));
    }

    public function test_old_backups_are_kept_on_a_sensible_schedule(): void
    {
        $keep = config('backup.cleanup.default_strategy');

        $this->assertGreaterThanOrEqual(7, $keep['keep_all_backups_for_days']);
        $this->assertGreaterThanOrEqual(8, $keep['keep_weekly_backups_for_weeks']);
        $this->assertGreaterThanOrEqual(2, $keep['keep_yearly_backups_for_years']);
        $this->assertSame(1, config('backup.monitor_backups.0.health_checks')[\Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class], 'alert after one missed night');
    }

    // ---- passwords and sessions -----------------------------------------------------------------

    public function test_production_also_rejects_passwords_found_in_known_data_breaches(): void
    {
        $rule = \Illuminate\Validation\Rules\Password::default();
        $before = (new \ReflectionClass($rule))->getProperty('uncompromised')->getValue($rule);
        $this->assertFalse($before, 'not in development: it needs internet access');

        $this->production();
        $production = \Illuminate\Validation\Rules\Password::default();
        $this->assertTrue((new \ReflectionClass($production))->getProperty('uncompromised')->getValue($production));
    }

    public function test_example_production_settings_are_complete_and_secure(): void
    {
        $env = file_get_contents(base_path('.env.production.example'));

        foreach (['APP_ENV=production', 'APP_DEBUG=false', 'APP_FORCE_HTTPS=true', 'SESSION_SECURE_COOKIE=true', 'GYM_ENFORCE_2FA=true', 'LOG_CHANNEL=daily', 'BACKUP_ARCHIVE_PASSWORD='] as $line) {
            $this->assertStringContainsString($line, $env);
        }

        $this->assertDoesNotMatchRegularExpression('/^APP_KEY=base64:/m', $env, 'a real key must never be committed');
        $this->assertDoesNotMatchRegularExpression('/^DB_PASSWORD=.+$/m', $env, 'no real password in the template');
    }
}
