<?php

namespace App\Policies;

use App\Models\Exercise;
use App\Models\User;

class ExercisePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('exercises.view');
    }

    public function view(User $actor, Exercise $exercise): bool
    {
        return $actor->can('exercises.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('exercises.create');
    }

    public function update(User $actor, Exercise $exercise): bool
    {
        return $actor->can('exercises.edit');
    }

    public function delete(User $actor, Exercise $exercise): bool
    {
        return $actor->can('exercises.delete');
    }
}
