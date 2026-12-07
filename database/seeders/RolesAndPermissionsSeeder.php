<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Support\Rbac;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: safe to run again after adding a module to config/gym.php.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Permissions created by *this* run, i.e. brand-new modules.
        $created = [];

        foreach (Rbac::systemPermissionNames() as $name) {
            $permission = Permission::findOrCreate($name, 'web');

            if ($permission->wasRecentlyCreated) {
                $created[] = $name;
            }
        }

        foreach (config('gym.roles') as $roleName => $defaults) {
            $role = Role::findOrCreate($roleName, 'web');

            if ($roleName === RoleName::SuperAdmin->value) {
                // Always everything, including custom permissions created in the UI.
                $role->syncPermissions(Permission::all());
            } elseif ($role->wasRecentlyCreated) {
                // New role: start from the configured defaults.
                $role->syncPermissions($defaults);
            } elseif ($grant = array_values(array_intersect($defaults, $created))) {
                // Existing role: only receive the permissions that are new in this run,
                // so changes made in the Roles screen are never overwritten.
                $role->givePermissionTo($grant);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
