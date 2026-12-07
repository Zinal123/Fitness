<?php

namespace App\Notifications\Channels;

use App\Models\MemberNotice;
use App\Models\User;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Saves a notification in the member's in-app notifications. Listed before "mail" in via(), so the notice is there
 * even when the email cannot be sent. A problem here must never stop the email.
 */
class InboxChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        // Mail to a bare address (no account) has no inbox.
        if (! $notifiable instanceof User || ! $notification instanceof InboxNotice) {
            return;
        }

        try {
            $data = $notification->toInbox($notifiable);

            $notice = MemberNotice::firstOrNew(['user_id' => $notifiable->id, 'key' => Str::limit($data['key'], 120, '')]);
            $notice->fill([
                'title' => Str::limit($data['title'], 147),
                'body' => Str::limit($data['body'], 500),
                'url' => $data['url'],
            ]);

            if ($notice->exists && ! $notice->isDirty(['title', 'body'])) {
                return;
            }

            // New words about the same thing: unread again, and back at the top.
            $notice->forceFill(['read_at' => null, 'notified_at' => now()])->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
