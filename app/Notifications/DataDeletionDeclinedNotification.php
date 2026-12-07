<?php

namespace App\Notifications;

use App\Models\DataRequest;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member the gym did not delete their account, and why. */
class DataDeletionDeclinedNotification extends Notification implements InboxNotice
{
    public function __construct(public DataRequest $request)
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
            'key' => "data-request:{$this->request->id}",
            'title' => 'About your request to delete your account',
            'body' => 'Your account has not been deleted yet. Open the page to read the gym\'s note.',
            'url' => route('my-data', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('About your request to delete your account')
            ->greeting("Hi {$notifiable->name},")
            ->line('Your account has not been deleted yet.')
            ->line('Note from the gym: '.$this->request->staff_note)
            ->action('Privacy and my data', route('my-data'));
    }
}
