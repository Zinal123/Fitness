<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts with a published password must never exist on a live site.
        if (app()->isProduction()) {
            $this->command?->warn('Skipped: demo accounts are not created in production. Use: php artisan gym:create-admin');

            return;
        }

        $password = config('gym.seed_password');

        $accounts = [
            ['Super Admin', 'superadmin@gym.test', RoleName::SuperAdmin],
            ['Gym Admin', 'admin@gym.test', RoleName::Admin],
            ['Demo Trainer', 'trainer@gym.test', RoleName::Trainer],
            ['Demo Customer', 'customer@gym.test', RoleName::Customer],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            $user = User::withTrashed()->firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => $password, 'is_active' => true],
            );

            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            $user->syncRoles($role->value);
        }

        // Sample members for local development only.
        if (app()->environment('local') && User::count() < 10) {
            User::factory()->count(15)->create()->each->assignRole(RoleName::Customer->value);
            User::factory()->count(2)->inactive()->create()->each->assignRole(RoleName::Customer->value);
        }
    }
}
