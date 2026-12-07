<?php

namespace App\Notifications;

use App\Models\ClientMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email copy of a message from the member's trainer. The message itself waits in "My messages". */
class ClientMessageNotification extends Notification
{
    public function __construct(public ClientMessage $message)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sender = $this->message->sender?->name ?? 'your gym';

        // An announcement has its own subject and needs no "X sent you a message" line.
        $mail = (new MailMessage)
            ->subject($this->message->title ?: "A message from {$sender}")
            ->greeting("Hi {$notifiable->name},");

        if (! $this->message->title) {
            $mail->line("{$sender} sent you a message:");
        }

        // One line per paragraph, so the text keeps its breaks.
        foreach (preg_split('/\R/', $this->message->body) as $line) {
            if (trim($line) !== '') {
                $mail->line($line);
            }
        }

        return $mail->action('Open my messages', route('my-messages'));
    }
}
