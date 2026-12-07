<?php

namespace App\Policies;

use App\Models\GymRule;
use App\Models\User;

class GymRulePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('rules.view');
    }

    public function view(User $actor, GymRule $rule): bool
    {
        return $actor->can('rules.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('rules.create');
    }

    public function update(User $actor, GymRule $rule): bool
    {
        return $actor->can('rules.edit');
    }

    public function delete(User $actor, GymRule $rule): bool
    {
        return $actor->can('rules.delete');
    }
}
