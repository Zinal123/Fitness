<?php

namespace App\Notifications\Contracts;

/**
 * A notification that is also kept in the member's in-app notifications (see Channels\InboxChannel).
 */
interface InboxNotice
{
    /**
     * What the member reads in the app. Keep it short and leave out anything sensitive (reasons, staff notes, message
     * text): the link leads to the page that shows it.
     *
     * "key" names the thing the notice is about. Sending the same key again never adds a second notice: it updates
     * the first one, and marks it unread only if the words changed (so a retried email stays quiet).
     *
     * "url" is a path on this site, made with route(name, [...], false).
     *
     * @return array{key: string, title: string, body: string, url: string|null}
     */
    public function toInbox(object $notifiable): array;
}
