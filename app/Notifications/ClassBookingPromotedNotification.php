<?php

namespace App\Notifications;

use App\Models\ClassBooking;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "A place opened up and it is yours": sent to the member who was first on a full session's waitlist.
 */
class ClassBookingPromotedNotification extends Notification implements InboxNotice
{
    public function __construct(public ClassBooking $booking)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        $session = $this->booking->session;

        return [
            'key' => "class-promoted:{$this->booking->id}:".$this->booking->queued_at?->timestamp,
            'title' => "You're in: {$session->gymClass->name}",
            'body' => 'A place opened and you moved off the waitlist for '.$session->starts_at->format('D d M \a\t H:i').'. If you cannot make it, please cancel.',
            'url' => route('my-classes', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $session = $this->booking->session;
        $class = $session->gymClass->name;

        return (new MailMessage)
            ->subject("You're in: a place opened in {$class}")
            ->greeting("Hi {$notifiable->name},")
            ->line("A place opened up and you have moved off the waitlist for {$class} on ".$session->starts_at->format('l, d M \a\t H:i').'.')
            ->line('If you can no longer make it, please cancel so someone else can take the place.')
            ->action('My classes', route('my-classes'));
    }
}
