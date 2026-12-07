<?php

namespace App\Notifications;

use App\Models\MembershipRequest;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Contracts\InboxNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member the gym approved or declined what they asked for. */
class MembershipRequestDecidedNotification extends Notification implements InboxNotice
{
    public function __construct(public MembershipRequest $request)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [InboxChannel::class, 'mail'];
    }

    public function toInbox(object $notifiable): array
    {
        $approved = $this->request->status === MembershipRequest::APPROVED;

        return [
            'key' => "membership-request:{$this->request->id}",
            'title' => $approved ? 'Your request was approved' : 'Your request was declined',
            'body' => "The gym answered your request ({$this->request->type_label}). Open it to see the answer and any note.",
            'url' => route('my-membership.requests', [], false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->request->status === MembershipRequest::APPROVED;

        $what = match ($this->request->type) {
            MembershipRequest::PAUSE => 'pause your membership',
            MembershipRequest::CANCEL => 'cancel your membership',
            default => 'refund a payment',
        };

        $mail = (new MailMessage)
            ->subject($approved ? 'Your request was approved' : 'Your request was declined')
            ->greeting("Hi {$notifiable->name},")
            ->line("The gym ".($approved ? 'approved' : 'declined')." your request to {$what}.");

        if ($this->request->staff_note) {
            $mail->line('Note from the gym: '.$this->request->staff_note);
        }

        return $mail->action('See my requests', route('my-membership.requests'));
    }
}
