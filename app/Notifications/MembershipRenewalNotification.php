<?php

namespace App\Notifications;

use App\Models\Membership;
use App\Models\Payment;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent instead of the plain expiry reminder to members who switched auto-renew on:
 * the next period is already set up, one tap away from paying.
 */
class MembershipRenewalNotification extends Notification implements InboxNotice
{
    public function __construct(public Membership $membership, public int $daysLeft, public Payment $payment)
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
            'key' => "membership-ending:{$this->membership->id}:{$this->membership->ends_on->toDateString()}",
            'title' => 'Your membership ends on '.$this->membership->ends_on->format('d M Y'),
            'body' => "Your {$this->membership->plan->name} renewal is ready to pay ({$this->payment->formatted_amount}). Nothing is charged until you pay.",
            'url' => route('my-payments.pay', $this->payment, false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plan = $this->membership->plan->name;
        $ends = $this->membership->ends_on;

        $when = match ($this->daysLeft) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in {$this->daysLeft} days",
        };

        return (new MailMessage)
            ->subject("Renew your {$plan} membership ({$when})")
            ->greeting("Hi {$notifiable->name},")
            ->line("Your {$plan} membership ends {$when}, on ".$ends->format('l, d M Y').'.')
            ->line("Your renewal is ready: {$this->payment->formatted_amount}, starting ".$this->payment->starts_on->format('l, d M Y').'.')
            ->action('Pay and keep training', route('my-payments.pay', $this->payment))
            ->line('Nothing is charged until you pay. To stop these emails, switch off auto-renew on My membership.');
    }
}
