<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The gym's week in a few lines, emailed to the people who may see reports. */
class WeeklyReportNotification extends Notification
{
    /** @param  array<string, string>  $lines  label => value, already formatted */
    public function __construct(public string $period, public array $lines)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Your gym\'s week: '.$this->period)
            ->greeting("Hi {$notifiable->name},")
            ->line("Here is how the gym did, {$this->period}.");

        foreach ($this->lines as $label => $value) {
            $mail->line("{$label}: {$value}");
        }

        return $mail->action('Open the reports', route('admin.reports.index'))
            ->line('You get this because you can see reports. An admin can switch the weekly email off on the Reports page.');
    }
}
