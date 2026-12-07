<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;

/**
 * Last-resort recovery for an owner who lost both their phone and their recovery codes and so
 * cannot reach the screen where another admin could reset them. Run on the server.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'gym:2fa-reset {email : Email address of the account}';

    protected $description = 'Remove two-step login from an account (for someone locked out of it)';

    public function handle(TwoFactorService $twoFactor): int
    {
        $user = User::withTrashed()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }

        $twoFactor->disable($user);

        $this->info("Two-step login removed for {$user->email}. They can set it up again after signing in.");

        return self::SUCCESS;
    }
}
