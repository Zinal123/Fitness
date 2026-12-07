<?php

namespace App\Notifications;

use App\Models\Membership;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your membership ends soon." Email only for now; add 'database', SMS or WhatsApp channels in via() when wanted.
 */
class MembershipExpiringNotification extends Notification implements InboxNotice
{
    public function __construct(public Membership $membership, public int $daysLeft)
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
            // One notice per end date: each later reminder updates it.
            'key' => "membership-ending:{$this->membership->id}:{$this->membership->ends_on->toDateString()}",
            'title' => 'Your membership ends on '.$this->membership->ends_on->format('d M Y'),
            'body' => "Your {$this->membership->plan->name} membership is about to end. Renew so you do not miss a session.",
            'url' => route('my-membership', [], false),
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
            ->subject($this->daysLeft <= 1 ? "Your {$plan} membership ends {$when}" : "Your {$plan} membership ends in {$this->daysLeft} days")
            ->greeting("Hi {$notifiable->name},")
            ->line("Your {$plan} membership ends {$when}, on ".$ends->format('l, d M Y').'.')
            ->line('Renew before then so you do not miss a session.')
            ->action('View my membership', route('my-membership'))
            ->line('You can also renew at the front desk.');
    }
}
