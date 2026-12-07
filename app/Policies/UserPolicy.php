<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can('users.view') && $this->mayTouch($actor, $target);
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('users.edit') && $this->mayTouch($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        // Nobody can delete their own account from the admin panel (lock-out protection).
        return $actor->can('users.delete')
            && $this->mayTouch($actor, $target)
            && ! $actor->is($target);
    }

    public function restore(User $actor, User $target): bool
    {
        // An erased account has nothing left to bring back.
        return $target->erased_at === null && $actor->can('users.delete') && $this->mayTouch($actor, $target);
    }

    /** Block, unblock or sign out of all devices. Never yourself (lock-out protection). */
    public function block(User $actor, User $target): bool
    {
        return $actor->can('users.block')
            && $this->mayTouch($actor, $target)
            && ! $actor->is($target);
    }

    /** Approve or reject a member's sign-up. Members only; never yourself. */
    public function review(User $actor, User $target): bool
    {
        return $actor->can('kyc.review')
            && $target->hasRole(\App\Enums\RoleName::Customer->value)
            && $this->mayTouch($actor, $target)
            && ! $actor->is($target);
    }

    /** Open a member's ID proof, photo or signature. Same people who see the approval queue; members only. */
    public function viewKyc(User $actor, User $target): bool
    {
        return $actor->can('kyc.view')
            && $target->hasRole(\App\Enums\RoleName::Customer->value)
            && $this->mayTouch($actor, $target);
    }

    /** Only super admins may see or manage other super admins. */
    private function mayTouch(User $actor, User $target): bool
    {
        return ! $target->isSuperAdmin() || $actor->isSuperAdmin();
    }
}
