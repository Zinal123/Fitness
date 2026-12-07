<?php

namespace App\Policies;

use App\Models\ClientNote;
use App\Models\User;

/**
 * Whoever may work with a client reads all of that client's notes (the controller checks the client).
 * A note can be changed or deleted by the person who wrote it, or by staff who work with every client.
 */
class ClientNotePolicy
{
    public function update(User $actor, ClientNote $note): bool
    {
        return $actor->can('client_notes.edit') && $this->ownsOrAll($actor, $note);
    }

    public function delete(User $actor, ClientNote $note): bool
    {
        return $actor->can('client_notes.delete') && $this->ownsOrAll($actor, $note);
    }

    private function ownsOrAll(User $actor, ClientNote $note): bool
    {
        return $note->author_id === $actor->id || $actor->can('schedules.all');
    }
}
