<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    /** The super-admin role is immutable: it bypasses every check anyway. */
    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.edit') && $role->name !== RoleName::SuperAdmin->value;
    }

    /** System roles are referenced by code and cannot be deleted. */
    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('roles.delete') && RoleName::tryFrom($role->name) === null;
    }
}
