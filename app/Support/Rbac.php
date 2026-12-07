<?php

namespace App\Support;

use App\Enums\RoleName;

/**
 * Helpers around the RBAC definition in config/gym.php.
 */
class Rbac
{
    /** @return array<string, array{label: string, actions: array<int, string>}> */
    public static function modules(): array
    {
        return config('gym.modules');
    }

    /** @return array<int, string> e.g. ["users.view", "users.create", ...] */
    public static function systemPermissionNames(): array
    {
        $names = [];

        foreach (self::modules() as $module => $definition) {
            foreach ($definition['actions'] as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    /** System permissions are referenced by code, so they can't be renamed or deleted. */
    public static function isSystemPermission(string $name): bool
    {
        return in_array($name, self::systemPermissionNames(), true);
    }

    public static function isSystemRole(string $name): bool
    {
        return RoleName::tryFrom($name) !== null;
    }

    /** "users.view" => "users" */
    public static function moduleOf(string $permission): string
    {
        return explode('.', $permission, 2)[0];
    }

    public static function moduleLabel(string $module): string
    {
        return self::modules()[$module]['label'] ?? ucfirst(str_replace('_', ' ', $module));
    }
}
