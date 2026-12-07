<?php

namespace App\Notifications;

use App\Models\FeedbackTicket;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member the gym answered their feedback, or resolved or closed it. The text itself stays in the app. */
class FeedbackUpdatedNotification extends Notification implements InboxNotice
{
    public function __construct(public FeedbackTicket $ticket, public string $event)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        $what = strtolower($this->ticket->kind_label);

        return [
            // Each reply and each change of status is its own notice.
            'key' => "feedback:{$this->ticket->id}:{$this->event}:".$this->ticket->replies()->count(),
            'title' => $this->event === 'reply' ? 'The gym replied to you' : "Your {$what} was {$this->event}",
            'body' => "Open your {$what} to read it.",
            'url' => route('my-feedback.show', $this->ticket, false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = strtolower($this->ticket->kind_label);

        $line = match ($this->event) {
            'resolved' => "The gym marked your {$what} as resolved.",
            'closed' => "The gym closed your {$what}.",
            default => "The gym replied to your {$what}.",
        };

        return (new MailMessage)
            ->subject($this->event === 'reply' ? 'The gym replied to you' : 'Update on your '.$what)
            ->greeting("Hi {$notifiable->name},")
            ->line($line)
            ->action('Read it', route('my-feedback.show', $this->ticket))
            ->line('Please do not reply to this email. Use the button to write back.');
    }
}
