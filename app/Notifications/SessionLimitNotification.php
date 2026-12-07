<?php

namespace App\Notifications;

use App\Models\Attendance;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member who is at the gym that their visit is about to reach the session limit, did, or was closed. */
class SessionLimitNotification extends Notification implements InboxNotice
{
    public function __construct(public Attendance $visit, public string $event, public int $limitMinutes)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        $title = match ($this->event) {
            'soon' => 'Your gym session is almost up',
            'ended' => 'Your gym session was closed',
            default => 'Your gym session is over the limit',
        };

        return [
            'key' => "visit:{$this->visit->id}:{$this->event}",
            'title' => $title,
            'body' => 'You checked in on '.$this->visit->checked_in_at->format('d M \a\t H:i').". A visit can last up to {$this->limitMinutes} minutes.",
            'url' => null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = $this->limitMinutes % 60 === 0 ? ($this->limitMinutes / 60).' hour(s)' : $this->limitMinutes.' minutes';
        $in = $this->visit->checked_in_at->format('H:i');

        [$subject, $line] = match ($this->event) {
            'soon' => ['Your gym session is almost up', "You checked in at {$in}. A visit can last up to {$hours}, and yours is about to reach that."],
            'ended' => ['Your gym session was closed', "You checked in at {$in}. A visit can last up to {$hours}, so the gym closed yours. If you are still training, please see the front desk."],
            default => ['Your gym session is over the limit', "You checked in at {$in}. A visit can last up to {$hours}, and yours has passed that. Please wrap up and check out at the front desk."],
        };

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hi {$notifiable->name},")
            ->line($line)
            ->line('Thank you for keeping the gym free for others.');
    }
}
