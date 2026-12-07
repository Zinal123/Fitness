<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

/**
 * Creates the first owner account on a fresh production server, where no demo accounts exist.
 * The password is asked for interactively (hidden) so it never lands in shell history.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'gym:create-admin
                            {--name= : Full name}
                            {--email= : Email address (this is the login)}';

    protected $description = 'Create a super-admin (owner) account';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Full name');
        $email = strtolower((string) ($this->option('email') ?: $this->ask('Email address')));
        $password = $this->secret('Password (hidden, at least 10 characters with upper and lower case letters and a number)');
        $confirm = $this->secret('Repeat the password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::findOrCreate(RoleName::SuperAdmin->value, 'web');

        $user = (new User(['name' => $name, 'email' => $email, 'password' => $password, 'is_active' => true]))
            ->forceFill(['email_verified_at' => now()]);
        $user->save();
        $user->assignRole($role);

        Audit::record('user.created_by_cli', $user, "Super admin {$email} created from the command line");

        $this->info("Super admin {$email} created.");

        if (config('gym.two_factor.enforce')) {
            $this->line('Two-step login is required for this role: you will be asked to set it up at your first sign-in.');
        }

        return self::SUCCESS;
    }
}
