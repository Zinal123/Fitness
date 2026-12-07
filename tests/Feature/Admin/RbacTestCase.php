<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class RbacTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * Customers have no workout schedule screen by default. Tests of that screen switch it on for the Customer role,
     * the same as ticking the two "My schedule" boxes in the Roles screen.
     */
    protected function giveCustomersTheSchedule(): void
    {
        \Spatie\Permission\Models\Role::findByName(RoleName::Customer->value)->givePermissionTo(['my_schedule.view', 'my_schedule.complete']);
    }

    protected function userWithRole(RoleName $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role->value);

        return $user;
    }

    protected function superAdmin(): User
    {
        return $this->userWithRole(RoleName::SuperAdmin);
    }

    protected function admin(): User
    {
        return $this->userWithRole(RoleName::Admin);
    }

    protected function customer(array $attributes = []): User
    {
        return $this->userWithRole(RoleName::Customer, $attributes);
    }
}
