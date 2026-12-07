<?php

namespace App\Notifications;

use App\Models\Penalty;
use App\Support\Money;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member that a penalty was added to their account and asks them to read and acknowledge it. */
class PenaltyIssuedNotification extends Notification implements InboxNotice
{
    public function __construct(public Penalty $penalty)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        return [
            'key' => "penalty:{$this->penalty->id}",
            'title' => 'A penalty was added to your account',
            'body' => 'Open Gym rules to read why, and to acknowledge it.',
            'url' => route('my-rules', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('A penalty was added to your account')
            ->greeting("Hi {$notifiable->name},")
            ->line('The gym added a penalty to your account.');

        if ($this->penalty->rule_title) {
            $mail->line('Rule: '.$this->penalty->rule_title);
        }

        $mail->line('Reason: '.$this->penalty->reason);

        if ($this->penalty->amount !== null) {
            $mail->line('Amount: '.Money::format($this->penalty->amount).' (paid at the front desk).');
        }

        return $mail->action('Read and acknowledge', route('my-rules'))
            ->line('If you think this is a mistake, please speak to the front desk.');
    }
}
