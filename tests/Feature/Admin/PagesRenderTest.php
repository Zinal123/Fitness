<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Renders every page as a super admin so template errors cannot slip through.
 */
class PagesRenderTest extends RbacTestCase
{
    public function test_every_page_renders_for_super_admin(): void
    {
        $super = $this->superAdmin();
        $member = $this->customer();
        $role = Role::findByName('admin');
        $custom = Permission::create(['name' => 'lockers.view']);

        $this->actingAs($super);

        foreach ([
            route('home'),
            route('dashboard'),
            route('profile.edit'),
            route('admin.users.index'),
            route('admin.users.index', ['status' => 'deleted', 'role' => 'customer', 'search' => 'x']),
            route('admin.users.create'),
            route('admin.users.show', $member),
            route('admin.users.edit', $member),
            route('admin.users.edit', $super),
            route('admin.roles.index'),
            route('admin.roles.create'),
            route('admin.roles.show', $role),
            route('admin.roles.show', Role::findByName('super-admin')),
            route('admin.roles.edit', $role),
            route('admin.permissions.index'),
            route('admin.permissions.create'),
            route('admin.permissions.edit', $custom),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dashboard_renders_for_customer_and_hides_admin_menu(): void
    {
        $this->actingAs($this->customer())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.users.index'))
            ->assertDontSee('Administration');
    }

    public function test_admin_menu_only_shows_permitted_modules(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('admin.users.index'))
            ->assertSee(route('admin.roles.index'))
            ->assertDontSee(route('admin.permissions.index'));
    }

    public function test_profile_can_be_updated_with_extra_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => '5551234567',
                'gender' => 'other',
                'date_of_birth' => '1990-01-01',
                'address' => 'Somewhere',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('5551234567', $user->fresh()->phone);
    }
}
