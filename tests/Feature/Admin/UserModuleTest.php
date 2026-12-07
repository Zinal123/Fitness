<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

class UserModuleTest extends RbacTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jane Member',
            'email' => 'jane@example.com',
            'phone' => '+1 555 123 4567',
            'gender' => 'female',
            'date_of_birth' => '1995-04-12',
            'address' => '1 Gym Street',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'is_active' => 1,
            'roles' => [Role::findByName('customer')->id],
        ], $overrides);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_customer_cannot_access_user_module(): void
    {
        $this->actingAs($this->customer());

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.users.create'))->assertForbidden();
        $this->post(route('admin.users.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);
    }

    public function test_admin_can_list_and_filter_users(): void
    {
        User::factory()->create(['name' => 'Zed Findable']);
        User::factory()->create(['name' => 'Someone Else']);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', ['search' => 'Findable']))
            ->assertOk()
            ->assertSee('Zed Findable')
            ->assertDontSee('Someone Else');
    }

    public function test_admin_cannot_see_super_admins(): void
    {
        $super = $this->superAdmin();

        $this->actingAs($this->admin());

        $this->get(route('admin.users.index'))->assertDontSee($super->email);
        $this->get(route('admin.users.show', $super))->assertForbidden();
        $this->get(route('admin.users.edit', $super))->assertForbidden();
        $this->delete(route('admin.users.destroy', $super))->assertForbidden();
    }

    public function test_admin_can_create_user_with_role_and_avatar(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->payload(['avatar' => UploadedFile::fake()->createWithContent('me.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))]))
            ->assertRedirect();

        $user = User::where('email', 'jane@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('customer'));
        $this->assertTrue($user->is_active);
        $this->assertNotSame('Str0ng-Passw0rd!', $user->password);
        Storage::disk('public')->assertExists($user->avatar);
    }

    public function test_admin_cannot_assign_super_admin_role(): void
    {
        $superRole = Role::findByName('super-admin');

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->payload(['roles' => [$superRole->id]]))
            ->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);
    }

    public function test_super_admin_can_assign_super_admin_role(): void
    {
        $superRole = Role::findByName('super-admin');

        $this->actingAs($this->superAdmin())
            ->post(route('admin.users.store'), $this->payload(['roles' => [$superRole->id]]))
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'jane@example.com')->firstOrFail()->isSuperAdmin());
    }

    public function test_validation_rejects_duplicate_email_and_weak_password(): void
    {
        User::factory()->create(['email' => 'jane@example.com']);

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->payload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_update_keeps_password_when_left_blank_and_syncs_roles(): void
    {
        $member = $this->customer();
        $oldHash = $member->password;
        $adminRole = Role::findByName('admin');

        $this->actingAs($this->admin())
            ->put(route('admin.users.update', $member), $this->payload([
                'name' => 'Renamed',
                'email' => $member->email,
                'password' => '',
                'password_confirmation' => '',
                'roles' => [$adminRole->id],
            ]))
            ->assertRedirect(route('admin.users.show', $member));

        $member->refresh();
        $this->assertSame('Renamed', $member->name);
        $this->assertSame($oldHash, $member->password);
        $this->assertTrue($member->hasRole('admin'));
        $this->assertFalse($member->hasRole('customer'));
    }

    public function test_user_cannot_change_own_roles_or_status(): void
    {
        $admin = $this->admin();
        $superRole = Role::findByName('super-admin');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), $this->payload([
                'email' => $admin->email,
                'roles' => [$superRole->id],
                'is_active' => 0,
            ]))
            ->assertSessionHasErrors('roles');

        // Without the roles field the update goes through but never touches role/status.
        $this->put(route('admin.users.update', $admin), collect($this->payload(['email' => $admin->email, 'is_active' => 0]))->except('roles')->all())
            ->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasRole('admin'));
    }

    public function test_cannot_delete_yourself_but_can_delete_and_restore_others(): void
    {
        $admin = $this->admin();
        $member = $this->customer();

        $this->actingAs($admin);

        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();

        $this->delete(route('admin.users.destroy', $member))->assertRedirect(route('admin.users.index'));
        $this->assertSoftDeleted($member);

        $this->patch(route('admin.users.restore', $member))->assertRedirect(route('admin.users.index'));
        $this->assertNotSoftDeleted($member);
    }

    public function test_super_admin_cannot_delete_themselves_even_with_bypass(): void
    {
        $super = $this->superAdmin();

        $this->actingAs($super)->delete(route('admin.users.destroy', $super))->assertForbidden();
        $this->assertNotSoftDeleted($super);
    }

    public function test_removing_permission_from_role_revokes_access(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();

        Role::findByName('admin')->revokePermissionTo('users.view');

        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_inactive_user_cannot_log_in_and_is_logged_out_mid_session(): void
    {
        $inactive = User::factory()->inactive()->create(['password' => 'Str0ng-Passw0rd!']);

        $this->post('/login', ['email' => $inactive->email, 'password' => 'Str0ng-Passw0rd!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $active = $this->customer();
        $this->actingAs($active)->get(route('dashboard'))->assertOk();

        $active->update(['is_active' => false]);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_registration_creates_a_customer(): void
    {
        $this->post('/register', [
            'name' => 'New Member',
            'email' => 'new@example.com',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertRedirect(route('dashboard'));

        $this->assertTrue(User::where('email', 'new@example.com')->firstOrFail()->hasRole(RoleName::Customer->value));
    }
}
