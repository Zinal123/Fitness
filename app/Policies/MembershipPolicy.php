<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\User;

class MembershipPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('memberships.view');
    }

    public function view(User $actor, Membership $membership): bool
    {
        return $actor->can('memberships.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('memberships.create');
    }

    /** Also covers cancelling. */
    public function update(User $actor, Membership $membership): bool
    {
        return $actor->can('memberships.edit');
    }

    /** Pausing a membership, or ending a pause early. */
    public function freeze(User $actor, Membership $membership): bool
    {
        return $actor->can('memberships.freeze');
    }

    /** Giving a membership extra days (override of the automatic expiry). */
    public function extend(User $actor, Membership $membership): bool
    {
        return $actor->can('memberships.extend');
    }

    public function delete(User $actor, Membership $membership): bool
    {
        return $actor->can('memberships.delete');
    }
}
