<?php

namespace Tests\Unit;

use App\Enums\RoleName;
use App\Support\Money;
use App\Support\Rbac;
use Tests\TestCase;

class SupportTest extends TestCase
{
    public function test_money_formats_whole_and_fractional_amounts(): void
    {
        config(['gym.currency' => '₹']);

        $this->assertSame('₹1,500', Money::format(1500));
        $this->assertSame('₹1,500', Money::format('1500.00'));
        $this->assertSame('₹99.50', Money::format(99.5));
        $this->assertSame('₹0', Money::format(0));
        $this->assertSame('₹0', Money::format(null));
        $this->assertSame('₹1,234,567', Money::format(1234567));
    }

    public function test_money_uses_the_configured_currency(): void
    {
        config(['gym.currency' => '$']);

        $this->assertSame('$25', Money::format(25));
    }

    public function test_every_module_in_config_expands_to_module_dot_action_permissions(): void
    {
        $names = Rbac::systemPermissionNames();

        $this->assertContains('users.view', $names);
        $this->assertContains('my_schedule.complete', $names);
        $this->assertContains('cycle.view', $names);
        $this->assertSame($names, array_unique($names), 'no duplicate permissions');

        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $name);
        }
    }

    public function test_default_role_permissions_only_reference_real_permissions(): void
    {
        $known = Rbac::systemPermissionNames();

        foreach (config('gym.roles') as $role => $permissions) {
            foreach ($permissions as $permission) {
                if ($permission === '*') {
                    continue;
                }

                $this->assertContains($permission, $known, "role {$role} lists unknown permission {$permission}");
            }
        }
    }

    public function test_every_system_role_has_a_default_set_and_an_enum_case(): void
    {
        foreach (RoleName::cases() as $role) {
            $this->assertArrayHasKey($role->value, config('gym.roles'));
            $this->assertTrue(Rbac::isSystemRole($role->value));
            $this->assertNotSame('', $role->label());
        }

        $this->assertFalse(Rbac::isSystemRole('front-desk'));
    }

    public function test_sensitive_permissions_are_not_given_to_the_wrong_roles_by_default(): void
    {
        $roles = config('gym.roles');

        $this->assertContains('cycle.view', $roles['trainer']);
        $this->assertNotContains('cycle.view', $roles['admin']);
        $this->assertNotContains('cycle.view', $roles['customer']);

        // Customers get only their own portal permissions.
        foreach ($roles['customer'] as $permission) {
            $this->assertStringStartsWith('my_', $permission);
        }
    }

    public function test_system_permissions_and_module_helpers(): void
    {
        $this->assertTrue(Rbac::isSystemPermission('users.view'));
        $this->assertFalse(Rbac::isSystemPermission('lockers.view'));
        $this->assertSame('users', Rbac::moduleOf('users.view'));
        $this->assertSame('Membership plans', Rbac::moduleLabel('plans'));
        $this->assertSame('Brand new', Rbac::moduleLabel('brand_new'));
    }
}
