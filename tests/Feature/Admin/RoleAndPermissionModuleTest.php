<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleAndPermissionModuleTest extends RbacTestCase
{
    public function test_customers_have_the_workout_schedule_by_default_but_the_owner_can_switch_it_off(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('my-schedule'))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('My schedule');

        // Un-ticking the two boxes in the Roles screen takes it away.
        Role::findByName('customer')->revokePermissionTo(['my_schedule.view', 'my_schedule.complete']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($customer->fresh())->get(route('my-schedule'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee("Today's workout");

        // Staff keep their Client schedules either way.
        $this->actingAs($this->userWithRole(\App\Enums\RoleName::Trainer))->get(route('admin.schedules.index'))->assertOk();
    }

    public function test_customer_cannot_see_roles_or_permissions(): void
    {
        $this->actingAs($this->customer());

        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('admin.permissions.index'))->assertForbidden();
    }

    public function test_default_admin_can_view_roles_but_not_change_them(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.roles.index'))->assertOk();
        $this->get(route('admin.roles.create'))->assertForbidden();
        $this->get(route('admin.permissions.index'))->assertForbidden();
    }

    public function test_super_admin_can_create_a_role_with_permissions(): void
    {
        $perms = Permission::whereIn('name', ['users.view', 'users.edit'])->pluck('id')->all();

        $this->actingAs($this->superAdmin())
            ->post(route('admin.roles.store'), ['name' => 'front-desk', 'permissions' => $perms])
            ->assertRedirect();

        $role = Role::findByName('front-desk');
        $this->assertEqualsCanonicalizing(['users.view', 'users.edit'], $role->permissions->pluck('name')->all());
    }

    public function test_new_role_grants_real_access(): void
    {
        $role = Role::create(['name' => 'front-desk']);
        $role->givePermissionTo('users.view');

        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.users.create'))->assertForbidden();
    }

    public function test_role_name_must_be_a_unique_slug(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.roles.store'), ['name' => 'Bad Name!'])->assertSessionHasErrors('name');
        $this->post(route('admin.roles.store'), ['name' => 'admin'])->assertSessionHasErrors('name');
    }

    public function test_system_roles_cannot_be_renamed_or_deleted_and_super_admin_is_immutable(): void
    {
        $this->actingAs($this->superAdmin());

        $admin = Role::findByName('admin');
        $this->put(route('admin.roles.update', $admin), ['name' => 'hacked'])->assertSessionHasErrors('name');
        $this->delete(route('admin.roles.destroy', $admin))->assertForbidden();

        $super = Role::findByName('super-admin');
        $this->get(route('admin.roles.edit', $super))->assertForbidden();
        $this->delete(route('admin.roles.destroy', $super))->assertForbidden();

        // Permissions of a system role can still be edited.
        $this->put(route('admin.roles.update', $admin), ['permissions' => [Permission::findByName('users.view')->id]])
            ->assertRedirect();
        $this->assertSame(['users.view'], $admin->fresh()->permissions->pluck('name')->all());
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'coach']);
        User::factory()->create()->assignRole($role);

        $this->actingAs($this->superAdmin())
            ->delete(route('admin.roles.destroy', $role))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['name' => 'coach']);
    }

    public function test_unused_custom_role_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'temp']);

        $this->actingAs($this->superAdmin())->delete(route('admin.roles.destroy', $role))->assertRedirect(route('admin.roles.index'));
        $this->assertDatabaseMissing('roles', ['name' => 'temp']);
    }

    public function test_super_admin_can_manage_custom_permissions(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.permissions.store'), ['module' => 'lockers', 'action' => 'view'])->assertRedirect();
        $permission = Permission::findByName('lockers.view');

        $this->put(route('admin.permissions.update', $permission), ['module' => 'lockers', 'action' => 'list'])->assertRedirect();
        $this->assertDatabaseHas('permissions', ['name' => 'lockers.list']);

        $this->delete(route('admin.permissions.destroy', $permission))->assertRedirect();
        $this->assertDatabaseMissing('permissions', ['name' => 'lockers.list']);
    }

    public function test_permission_validation_and_system_permissions_are_protected(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.permissions.store'), ['module' => 'Bad Module', 'action' => 'view'])->assertSessionHasErrors('module');
        $this->post(route('admin.permissions.store'), ['module' => 'users', 'action' => 'view'])->assertSessionHasErrors('name');

        $system = Permission::findByName('users.view');
        $this->get(route('admin.permissions.edit', $system))->assertForbidden();
        $this->delete(route('admin.permissions.destroy', $system))->assertForbidden();
    }

    public function test_super_admin_passes_permission_checks_without_assignments(): void
    {
        $super = $this->superAdmin();
        $super->syncPermissions([]);
        Role::findByName('super-admin')->syncPermissions([]);

        $this->actingAs($super)->get(route('admin.permissions.index'))->assertOk();
    }
}
