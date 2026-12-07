<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Video;

class VideoPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('videos.view');
    }

    public function view(User $actor, Video $video): bool
    {
        return $actor->can('videos.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('videos.create');
    }

    public function update(User $actor, Video $video): bool
    {
        return $actor->can('videos.edit');
    }

    public function delete(User $actor, Video $video): bool
    {
        return $actor->can('videos.delete');
    }

    /** Making a video visible to members, or hiding it again. */
    public function publish(User $actor, Video $video): bool
    {
        return $actor->can('videos.publish');
    }
}
