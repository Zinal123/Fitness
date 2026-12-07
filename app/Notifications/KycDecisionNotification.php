<?php

namespace App\Notifications;

use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member that their sign-up was approved, or rejected (with the reason). */
class KycDecisionNotification extends Notification implements InboxNotice
{
    public function __construct(public string $status, public ?string $reason = null)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        $approved = $this->status === 'approved';

        return [
            'key' => "sign-up:{$this->status}:".$notifiable->kyc_reviewed_at?->timestamp,
            'title' => $approved ? 'Your sign-up is approved' : 'Your sign-up needs a change',
            'body' => $approved ? 'You can now use your member area.' : 'Open your sign-up page to see what to change.',
            'url' => $approved ? route('dashboard', [], false) : route('kyc.status', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->status === 'approved') {
            return (new MailMessage)
                ->subject('Your sign-up is approved')
                ->greeting("Hi {$notifiable->name},")
                ->line('Your sign-up has been approved. You can now use your member area.')
                ->action('Open my dashboard', route('dashboard'));
        }

        return (new MailMessage)
            ->subject('Your sign-up needs a change')
            ->greeting("Hi {$notifiable->name},")
            ->line('We could not approve your sign-up yet.')
            ->line('Reason: '.$this->reason)
            ->line('Please fix your details and send it for review again.')
            ->action('See what to change', route('kyc.status'));
    }
}
