<?php

namespace App\Policies;

use App\Models\MembershipPlan;
use App\Models\User;

class MembershipPlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('plans.view');
    }

    public function view(User $actor, MembershipPlan $plan): bool
    {
        return $actor->can('plans.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('plans.create');
    }

    public function update(User $actor, MembershipPlan $plan): bool
    {
        return $actor->can('plans.edit');
    }

    public function delete(User $actor, MembershipPlan $plan): bool
    {
        return $actor->can('plans.delete');
    }
}
