<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Production gets only what the software needs to work (roles, permissions and the exercise library).
     * Demo accounts, sample members, placeholder prices and fake visits are development-only; the first owner
     * is created with:  php artisan gym:create-admin
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->call([
                RolesAndPermissionsSeeder::class,
                ExerciseSeeder::class,
            ]);

            return;
        }

        $this->call([
            RolesAndPermissionsSeeder::class,
            UserSeeder::class,
            ExerciseSeeder::class,
            MembershipPlanSeeder::class,
            AttendanceSeeder::class,
            GymClassSeeder::class,
            BodyMeasurementSeeder::class,
        ]);
    }
}
