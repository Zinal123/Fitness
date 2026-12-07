<?php

namespace App\Notifications;

use App\Models\ClassBooking;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your class starts soon": sent a couple of hours before a booked session.
 */
class ClassReminderNotification extends Notification implements InboxNotice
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
            'key' => "class-reminder:{$this->booking->id}:{$session->starts_at->timestamp}",
            'title' => "Reminder: {$session->gymClass->name} at ".$session->starts_at->format('H:i'),
            'body' => 'Your class starts on '.$session->starts_at->format('D d M \a\t H:i').'. If you cannot make it, please cancel.',
            'url' => route('my-classes', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $session = $this->booking->session;
        $class = $session->gymClass;

        return (new MailMessage)
            ->subject("Reminder: {$class->name} at ".$session->starts_at->format('H:i'))
            ->greeting("Hi {$notifiable->name},")
            ->line("{$class->name} starts today at ".$session->starts_at->format('H:i').($class->trainer ? " with {$class->trainer->name}" : '').'.')
            ->line('If you cannot make it, please cancel so someone on the waitlist can take your place.')
            ->action('My classes', route('my-classes'));
    }
}
