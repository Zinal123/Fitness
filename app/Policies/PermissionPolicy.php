<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Rbac;
use Spatie\Permission\Models\Permission;

class PermissionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('permissions.view');
    }

    public function view(User $actor, Permission $permission): bool
    {
        return $actor->can('permissions.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('permissions.create');
    }

    /** Permissions defined in config/gym.php are referenced by code: read-only. */
    public function update(User $actor, Permission $permission): bool
    {
        return $actor->can('permissions.edit') && ! Rbac::isSystemPermission($permission->name);
    }

    public function delete(User $actor, Permission $permission): bool
    {
        return $actor->can('permissions.delete') && ! Rbac::isSystemPermission($permission->name);
    }
}
