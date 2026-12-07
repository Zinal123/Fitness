<?php

namespace App\Services;

use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\User;
use App\Notifications\FeedbackUpdatedNotification;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a feedback ticket: the member sends it, staff answer and set the status, the member may answer back until it is closed.
 */
class FeedbackService
{
    public function open(User $member, string $kind, string $subject, string $body): FeedbackTicket
    {
        $active = FeedbackTicket::where('customer_id', $member->id)->notClosed()->count();

        if ($active >= FeedbackTicket::MAX_ACTIVE_PER_MEMBER) {
            throw ValidationException::withMessages(['subject' => 'You already have '.FeedbackTicket::MAX_ACTIVE_PER_MEMBER.' open items. Please wait for the gym to answer before sending more.']);
        }

        $ticket = FeedbackTicket::create([
            'customer_id' => $member->id,
            'kind' => $kind,
            'subject' => trim($subject),
            'body' => trim($body),
            'status' => FeedbackTicket::OPEN,
            'last_reply_from' => 'member',
            'last_reply_at' => now(),
        ]);

        Audit::record('feedback.opened', $ticket, "{$ticket->auditLabel()} was sent ({$kind})", [], $member->id);

        return $ticket;
    }

    /** The member writes back. A resolved ticket opens again; a closed one is final. */
    public function memberReply(FeedbackTicket $ticket, User $member, string $body): FeedbackReply
    {
        abort_unless($ticket->customer_id === $member->id, 404);

        if ($ticket->isClosed()) {
            throw ValidationException::withMessages(['body' => 'This item is closed. Please send a new one if you need to.']);
        }

        return $this->addReply($ticket, $member, false, $body, function (FeedbackTicket $t) {
            if ($t->status === FeedbackTicket::RESOLVED) {
                $t->status = FeedbackTicket::OPEN;
                $t->resolved_at = null;
            }
        });
    }

    /** Staff answer. The first answer moves an open ticket to "in progress". The member is emailed. */
    public function staffReply(FeedbackTicket $ticket, User $staff, string $body): FeedbackReply
    {
        if ($ticket->isClosed()) {
            throw ValidationException::withMessages(['body' => 'This item is closed. Open it again before replying.']);
        }

        $reply = $this->addReply($ticket, $staff, true, $body, function (FeedbackTicket $t) use ($staff) {
            $t->handled_by = $staff->id;

            if ($t->status === FeedbackTicket::OPEN) {
                $t->status = FeedbackTicket::IN_PROGRESS;
            }
        });

        $this->tell($ticket, 'reply');

        return $reply;
    }

    /** Staff set the status (resolve, close, or open it again). Resolving or closing emails the member. */
    public function setStatus(FeedbackTicket $ticket, User $staff, string $status): void
    {
        if (! array_key_exists($status, FeedbackTicket::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        if ($ticket->status === $status) {
            return;
        }

        $done = in_array($status, [FeedbackTicket::RESOLVED, FeedbackTicket::CLOSED], true);

        $ticket->forceFill([
            'status' => $status,
            'handled_by' => $staff->id,
            'resolved_at' => $done ? now() : null,
        ])->save();

        Audit::record('feedback.status', $ticket, "{$ticket->auditLabel()} set to {$status}", [], $staff->id);

        if ($done) {
            $this->tell($ticket, $status);
        }
    }

    private function addReply(FeedbackTicket $ticket, User $author, bool $fromStaff, string $body, callable $adjust): FeedbackReply
    {
        return DB::transaction(function () use ($ticket, $author, $fromStaff, $body, $adjust) {
            if ($ticket->replies()->count() >= FeedbackTicket::MAX_REPLIES) {
                throw ValidationException::withMessages(['body' => 'This conversation is too long. Please send a new item.']);
            }

            $reply = $ticket->replies()->create(['user_id' => $author->id, 'from_staff' => $fromStaff, 'body' => trim($body)]);

            $adjust($ticket);
            $ticket->forceFill(['last_reply_from' => $fromStaff ? 'staff' : 'member', 'last_reply_at' => now()])->save();

            Audit::record($fromStaff ? 'feedback.staff_replied' : 'feedback.member_replied', $ticket, "{$ticket->auditLabel()} got a reply", [], $author->id);

            return $reply;
        });
    }

    /** A mail problem must not undo what was saved. */
    private function tell(FeedbackTicket $ticket, string $event): void
    {
        try {
            $ticket->customer->notify(new FeedbackUpdatedNotification($ticket, $event));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
