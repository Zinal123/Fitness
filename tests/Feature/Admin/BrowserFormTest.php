<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A real browser submits every form value as text ("3", "1"), while most tests hand PHP numbers to the app.
 * That difference once hid a bug (saving a user failed with "There is no role named `3`"). These tests send
 * every value as text, exactly like a browser, for each form that carries ids.
 */
class BrowserFormTest extends RbacTestCase
{
    private const STRONG = 'Str0ng-Passw0rd!';

    /** Turn every number/boolean in a payload into the text a browser would send. */
    private function asBrowser(array $payload): array
    {
        return array_map(
            fn ($value) => is_array($value) ? $this->asBrowser($value) : (is_bool($value) ? ($value ? '1' : '0') : (string) $value),
            $payload,
        );
    }

    private function userForm(User $user, array $overrides = []): array
    {
        return $this->asBrowser($overrides + [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '9876543210',
            'gender' => 'female',
            'is_active' => 1,
            'password' => '',
            'password_confirmation' => '',
            'roles' => $user->roles->pluck('id')->all(),
        ]);
    }

    public function test_the_exact_bug_report_changing_a_users_gender_from_male_to_female(): void
    {
        $member = $this->customer(['gender' => 'male']);
        $member->load('roles');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $member), $this->userForm($member))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.show', $member));

        $member->refresh();
        $this->assertSame('female', $member->gender);
        $this->assertTrue($member->hasRole('customer'), 'their role is untouched');
    }

    public function test_a_users_role_can_be_changed_from_the_browser_form(): void
    {
        $member = $this->customer();
        $member->load('roles');
        $trainerRole = Role::findByName('trainer');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $member), $this->userForm($member, ['roles' => [$trainerRole->id]]))
            ->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertTrue($member->hasRole('trainer'));
        $this->assertFalse($member->hasRole('customer'));
    }

    public function test_several_roles_at_once_from_the_browser_form(): void
    {
        $member = $this->customer();
        $member->load('roles');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $member), $this->userForm($member, [
                'roles' => [Role::findByName('customer')->id, Role::findByName('trainer')->id],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['customer', 'trainer'], $member->fresh()->getRoleNames()->all());
    }

    public function test_creating_a_user_from_the_browser_form(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->asBrowser([
            'name' => 'Browser Created', 'email' => 'browser@example.com', 'phone' => '9876543210', 'gender' => 'male',
            'is_active' => 1, 'password' => self::STRONG, 'password_confirmation' => self::STRONG,
            'roles' => [Role::findByName('customer')->id],
        ]))->assertSessionHasNoErrors();

        $created = User::where('email', 'browser@example.com')->firstOrFail();
        $this->assertTrue($created->hasRole('customer'));
        $this->assertTrue($created->hasVerifiedEmail());
    }

    public function test_editing_yourself_from_the_browser_form_leaves_your_role_alone(): void
    {
        $admin = $this->admin();
        $admin->load('roles');

        // The form disables the role and status fields for your own account, so they are simply not sent.
        $form = $this->userForm($admin, ['gender' => 'other']);
        unset($form['roles'], $form['is_active']);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), $form)->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertSame('other', $admin->gender);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->is_active);
    }

    public function test_a_role_form_from_the_browser_saves_its_permissions(): void
    {
        $super = $this->superAdmin();
        $view = Permission::findByName('users.view')->id;
        $edit = Permission::findByName('users.edit')->id;

        $this->actingAs($super)
            ->post(route('admin.roles.store'), $this->asBrowser(['name' => 'front-desk', 'permissions' => [$view, $edit]]))
            ->assertSessionHasNoErrors();

        $role = Role::findByName('front-desk');
        $this->assertEqualsCanonicalizing(['users.view', 'users.edit'], $role->permissions->pluck('name')->all());

        // Edit it again: drop one, add another.
        $plansView = Permission::findByName('plans.view')->id;
        $this->put(route('admin.roles.update', $role), $this->asBrowser(['name' => 'front-desk', 'permissions' => [$view, $plansView]]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['users.view', 'plans.view'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_editing_a_system_role_from_the_browser_form(): void
    {
        $trainer = Role::findByName('trainer');
        $ids = $trainer->permissions->pluck('id')->all();

        $this->actingAs($this->superAdmin())
            ->put(route('admin.roles.update', $trainer), $this->asBrowser(['permissions' => $ids]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing($ids, $trainer->fresh()->permissions->pluck('id')->all());
    }

    public function test_a_role_form_with_nothing_ticked_clears_the_permissions(): void
    {
        $role = Role::create(['name' => 'temp-role']);
        $role->givePermissionTo('users.view');

        // Browsers send nothing at all for a group of unticked checkboxes.
        $this->actingAs($this->superAdmin())
            ->put(route('admin.roles.update', $role), ['name' => 'temp-role'])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_the_id_helper_turns_text_into_integers_and_drops_nothing(): void
    {
        $this->assertSame([3, 7, 12], \App\Services\UserService::ids(['3', '7', 12]));
        $this->assertSame([], \App\Services\UserService::ids([]));
    }
}
