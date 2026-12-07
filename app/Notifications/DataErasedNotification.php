<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The last message to a former member: their data has been erased. Sent to the address they had. */
class DataErasedNotification extends Notification
{
    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account has been deleted')
            ->greeting('Hello,')
            ->line('As you asked, your account and personal data have been deleted.')
            ->line('The gym keeps its payment records for its accounts, no longer linked to your name or contact details in the app. Copies in the gym\'s backups disappear as those backups expire.')
            ->line('This is the last message about this account.');
    }
}
