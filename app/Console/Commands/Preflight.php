<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Go-live checklist. Run on the server before opening the site to members, and after every deploy:
 *
 *     php artisan gym:preflight
 *
 * Exit code is 1 if anything blocks a safe launch, so it can gate a deployment script.
 * On a development machine the production-only problems are shown as warnings instead.
 */
class Preflight extends Command
{
    protected $signature = 'gym:preflight {--strict : Treat warnings as failures too}';

    protected $description = 'Check that this installation is ready to be opened to real members';

    private bool $production;

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> level, title, detail, how to fix */
    private array $results = [];

    public function handle(): int
    {
        $this->production = app()->isProduction();

        $this->checkEnvironment();
        $this->checkDatabase();
        $this->checkAccounts();
        $this->checkSecurity();
        $this->checkMailAndBackups();
        $this->checkPayments();
        $this->checkServer();

        return $this->report();
    }

    // ---- checks ---------------------------------------------------------------------------------

    private function checkEnvironment(): void
    {
        $this->add($this->production ? 'pass' : 'warn', 'Environment', 'APP_ENV='.app()->environment(), 'Set APP_ENV=production on the live server.');

        $this->add(
            ! config('app.debug') ? 'pass' : ($this->production ? 'fail' : 'warn'),
            'Debug mode off',
            config('app.debug') ? 'APP_DEBUG=true shows internal errors, file paths and settings to visitors' : 'APP_DEBUG=false',
            'Set APP_DEBUG=false.',
        );

        $this->add(filled(config('app.key')) ? 'pass' : 'fail', 'Application key', filled(config('app.key')) ? 'set' : 'missing', 'Run: php artisan key:generate (and keep the key safe: encrypted data cannot be read without it).');

        $https = str_starts_with((string) config('app.url'), 'https://');
        $this->add($https ? 'pass' : ($this->production ? 'fail' : 'warn'), 'Site address uses https', 'APP_URL='.config('app.url'), 'Set APP_URL to the https:// address and install a TLS certificate.');

        $this->add(config('app.force_https') ? 'pass' : 'warn', 'HTTPS enforced', config('app.force_https') ? 'APP_FORCE_HTTPS=true' : 'APP_FORCE_HTTPS is off', 'Set APP_FORCE_HTTPS=true.');

        $cookie = config('session.secure');
        $this->add($cookie ? 'pass' : 'warn', 'Secure session cookie', $cookie ? 'SESSION_SECURE_COOKIE=true' : 'cookies may travel over plain http', 'Set SESSION_SECURE_COOKIE=true once the site is on https.');

        $this->add(config('app.timezone') !== 'UTC' ? 'pass' : 'warn', 'Timezone', 'APP_TIMEZONE='.config('app.timezone'), "Set APP_TIMEZONE to the gym's timezone, otherwise \"today\" rolls over at the wrong hour.");
    }

    private function checkDatabase(): void
    {
        try {
            DB::select('select 1');
            $this->add('pass', 'Database connection', config('database.default').' / '.config('database.connections.'.config('database.default').'.database'), '');
        } catch (\Throwable $e) {
            $this->add('fail', 'Database connection', 'cannot connect: '.$e->getMessage(), 'Check DB_* settings and that the database server is running.');

            return;
        }

        $pending = collect(app('migrator')->getMigrationFiles(database_path('migrations')))
            ->keys()
            ->diff(app('migrator')->getRepository()->getRan())
            ->count();

        $this->add($pending === 0 ? 'pass' : 'fail', 'Database is up to date', $pending === 0 ? 'no pending migrations' : "{$pending} migration(s) still to run", 'Run: php artisan migrate --force');
    }

    private function checkAccounts(): void
    {
        try {
            $supers = User::role(RoleName::SuperAdmin->value)->count();
            $this->add($supers > 0 ? 'pass' : 'fail', 'An owner account exists', "{$supers} super admin(s)", 'Create one: php artisan gym:create-admin');

            $demo = User::withTrashed()->where('email', 'like', '%@gym.test')->count();
            $this->add($demo === 0 ? 'pass' : ($this->production ? 'fail' : 'warn'), 'No demo accounts', $demo === 0 ? 'none found' : "{$demo} demo account(s) (@gym.test) with a known password", 'Delete the demo users before opening to the public.');

            $default = config('gym.seed_password');
            $weak = User::query()->role([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Trainer->value])->get()
                ->filter(fn (User $u) => Hash::check($default, $u->password))
                ->count();
            $this->add($weak === 0 ? 'pass' : ($this->production ? 'fail' : 'warn'), 'No staff on the default password', $weak === 0 ? 'ok' : "{$weak} staff account(s) still use the seed password", 'Change those passwords (or delete the accounts).');
        } catch (\Throwable) {
            $this->add('fail', 'Accounts', 'could not be checked (is the database ready?)', '');
        }
    }

    private function checkSecurity(): void
    {
        $enforced = config('gym.two_factor.enforce');
        $this->add($enforced ? 'pass' : 'warn', 'Two-step login required for admins', $enforced ? 'GYM_ENFORCE_2FA=true for '.implode(', ', config('gym.two_factor.required_roles')) : 'not enforced', 'Set GYM_ENFORCE_2FA=true.');

        $this->add(app()->bound('encrypter') && filled(config('app.key')) ? 'pass' : 'fail', 'Health data encrypted at rest', 'cycle details use the application key', 'Make sure APP_KEY is set and backed up.');

        $link = file_exists(public_path('storage'));
        $this->add($link ? 'pass' : 'warn', 'Photo storage linked', $link ? 'public/storage exists' : 'public/storage is missing, uploaded photos will not show', 'Run: php artisan storage:link');

        $writable = is_writable(storage_path('logs')) && is_writable(storage_path('framework'));
        $this->add($writable ? 'pass' : 'fail', 'Storage folders writable', $writable ? 'ok' : 'the web server cannot write to storage/', 'Give the web server user write access to storage/ and bootstrap/cache/.');
    }

    private function checkMailAndBackups(): void
    {
        $mailer = config('mail.default');
        $realMail = ! in_array($mailer, ['log', 'array'], true);
        $this->add($realMail ? 'pass' : ($this->production ? 'fail' : 'warn'), 'Real email sending', "MAIL_MAILER={$mailer}", 'Configure SMTP (or a mail service). Without it, verification and password-reset emails are never delivered.');

        $hasPassword = filled(config('backup.backup.password'));
        $this->add($hasPassword ? 'pass' : ($this->production ? 'fail' : 'warn'), 'Backups are password-protected', $hasPassword ? 'BACKUP_ARCHIVE_PASSWORD set' : 'no archive password (the backup contains your secrets file)', 'Set BACKUP_ARCHIVE_PASSWORD to a long random value and store it somewhere safe.');

        $disks = config('backup.backup.destination.disks');
        $offsite = collect($disks)->contains(fn ($disk) => $disk !== 'local');
        $this->add($offsite ? 'pass' : 'warn', 'Backup copy off this server', implode(', ', $disks), 'Add an off-site disk (e.g. s3) to BACKUP_DISKS. A backup stored only on this machine is lost with it.');

        $latest = $this->latestBackupAge();
        $this->add(
            $latest !== null && $latest <= 2 ? 'pass' : 'warn',
            'A recent backup exists',
            $latest === null ? 'none found' : "newest is {$latest} day(s) old",
            'Run: php artisan backup:run  (and make sure the scheduler is running, see below).',
        );
    }

    private function checkPayments(): void
    {
        $biz = config('gym.business');
        $this->add(
            filled($biz['address']) ? 'pass' : 'warn',
            'Receipts carry the gym details',
            filled($biz['address']) ? $biz['name'] : 'GYM_BUSINESS_ADDRESS is empty, receipts carry no address',
            'Set GYM_BUSINESS_NAME, GYM_BUSINESS_ADDRESS, GYM_BUSINESS_PHONE (and GYM_BUSINESS_GSTIN if GST-registered).',
        );

        $keyId = (string) config('services.razorpay.key_id');
        $secret = config('services.razorpay.key_secret');

        if ($keyId === '' && blank($secret)) {
            $this->add('info', 'Online payments', 'off: members pay at the front desk', 'To accept UPI/cards online, set RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET and RAZORPAY_WEBHOOK_SECRET (see docs/DEPLOYMENT.md).');

            return;
        }

        $this->add(filled($keyId) && filled($secret) ? 'pass' : 'fail', 'Razorpay keys', filled($keyId) && filled($secret) ? 'key id and secret set' : 'only one of RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET is set', 'Set both from the Razorpay dashboard (Account & Settings, API keys).');

        $test = str_starts_with($keyId, 'rzp_test_');
        $this->add($test ? ($this->production ? 'fail' : 'warn') : 'pass', 'Razorpay is in live mode', $test ? 'test keys (rzp_test_...): no real money moves' : 'live keys', 'Switch the dashboard to Live mode and use the live key id and secret.');

        $hook = filled(config('services.razorpay.webhook_secret'));
        $this->add($hook ? 'pass' : 'warn', 'Razorpay webhook secret', $hook ? 'RAZORPAY_WEBHOOK_SECRET set' : 'missing: a member who pays and then closes the browser is not activated automatically', 'Add the webhook https://<your site>/webhooks/razorpay in the Razorpay dashboard and put its secret in RAZORPAY_WEBHOOK_SECRET.');
    }

    private function checkServer(): void
    {
        $php = PHP_VERSION;
        $this->add(version_compare($php, '8.3.0', '>=') ? 'pass' : 'warn', 'PHP version', $php, 'PHP 8.2 stops receiving security fixes at the end of 2026. Laravel 10 runs on PHP 8.1 to 8.3, so use PHP 8.3 on the live server.');

        // The project is required to stay on Laravel 10, which the Laravel team no longer patches.
        $legacy = version_compare(app()->version(), '11.0.0', '<');
        $this->add(
            $legacy ? 'warn' : 'pass',
            'Framework security support',
            'Laravel '.app()->version().($legacy ? ' (no longer patched upstream)' : ''),
            'Run "composer audit" regularly; keep APP_DEBUG=false. See the README section "Staying on Laravel 10".',
        );

        $this->add('info', 'Scheduler', 'cannot be detected from here', 'Backups, membership-expiry reminder emails and audit pruning only run if the server calls "php artisan schedule:run" every minute (cron on Linux, Task Scheduler on Windows).');
    }

    // ---- output ---------------------------------------------------------------------------------

    private function add(string $level, string $title, string $detail, string $fix): void
    {
        $this->results[] = [$level, $title, $detail, $fix];
    }

    private function latestBackupAge(): ?int
    {
        try {
            $disk = Storage::disk(config('backup.backup.destination.disks')[0] ?? 'local');
            $name = config('backup.backup.name');
            $newest = collect($disk->files($name))->filter(fn ($f) => str_ends_with($f, '.zip'))->map(fn ($f) => $disk->lastModified($f))->max();

            return $newest ? (int) floor((time() - $newest) / 86400) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function report(): int
    {
        $symbols = ['pass' => '<info>  PASS </info>', 'warn' => '<comment>  WARN </comment>', 'fail' => '<error>  FAIL </error>', 'info' => '  INFO '];

        $this->newLine();
        $this->line($this->production ? ' Go-live checklist (production)' : ' Go-live checklist (development machine: production-only problems are shown as warnings)');
        $this->newLine();

        foreach ($this->results as [$level, $title, $detail, $fix]) {
            $this->line($symbols[$level].' '.str_pad($title, 38).' '.$detail);

            if (in_array($level, ['warn', 'fail', 'info'], true) && $fix !== '') {
                $this->line('         <fg=gray>→ '.$fix.'</>');
            }
        }

        $count = fn (string $level) => count(array_filter($this->results, fn ($r) => $r[0] === $level));
        $fails = $count('fail') + ($this->option('strict') ? $count('warn') : 0);

        $this->newLine();
        $this->line(sprintf(' %d passed, %d warning(s), %d failure(s)', $count('pass'), $count('warn'), $count('fail')));
        $this->line($fails === 0 ? ' <info>Ready.</info>' : ' <error>Not ready: fix the FAIL items above.</error>');
        $this->newLine();

        return $fails === 0 ? self::SUCCESS : self::FAILURE;
    }
}
