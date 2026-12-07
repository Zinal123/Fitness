<?php

namespace App\Notifications;

use App\Models\ClassSession;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "The session you booked will not run": sent to everyone who had a place or a waitlist spot.
 */
class ClassSessionCancelledNotification extends Notification implements InboxNotice
{
    public function __construct(public ClassSession $session, public ?string $reason = null)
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
            'key' => "class-cancelled:{$this->session->id}",
            'title' => "{$this->session->gymClass->name} is cancelled",
            'body' => 'The class on '.$this->session->starts_at->format('D d M \a\t H:i').' has been cancelled and your booking released.'.($this->reason ? ' Reason: '.$this->reason : ''),
            'url' => route('my-classes', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $class = $this->session->gymClass->name;

        $mail = (new MailMessage)
            ->subject("{$class} on ".$this->session->starts_at->format('d M').' is cancelled')
            ->greeting("Hi {$notifiable->name},")
            ->line("Sorry, {$class} on ".$this->session->starts_at->format('l, d M \a\t H:i').' has been cancelled.');

        if ($this->reason) {
            $mail->line('Reason: '.$this->reason);
        }

        return $mail->line('Your booking was released. Have a look at the timetable for another session.')->action('My classes', route('my-classes'));
    }
}
