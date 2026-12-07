<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Broadcast;
use App\Models\ClientMessage;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\ClientMessageNotification;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Announcements: who is in an audience, and delivering one (an inbox message for every member, plus an email).
 */
class BroadcastService
{
    /** Membership running out within this many days counts as "ending soon". */
    public const EXPIRING_DAYS = 7;

    /** @var array<string, string> */
    public const AUDIENCES = [
        'all' => 'Every member',
        'active_membership' => 'Members with an active membership',
        'expiring' => 'Members whose membership ends within 7 days',
        'frozen' => 'Members whose membership is paused',
        'expired' => 'Members whose membership has ended',
        'no_membership' => 'Members who never had a membership',
        'trainer' => 'The clients of one trainer',
    ];

    /** Members who can be reached: customers with a live account whose sign-up is approved. */
    private function members(): Builder
    {
        return User::query()
            ->role(RoleName::Customer->value)
            ->where('users.is_active', true)
            ->where('users.kyc_status', 'approved');
    }

    public function audience(string $audience, ?int $trainerId = null): Builder
    {
        $query = $this->members();

        return match ($audience) {
            'active_membership' => $query->withSubscription('active'),
            'expiring' => $query->whereHas('memberships', fn ($m) => $m->expiringWithin(self::EXPIRING_DAYS)),
            'frozen' => $query->withSubscription('frozen'),
            'expired' => $query->withSubscription('expired'),
            'no_membership' => $query->withSubscription('none'),
            'trainer' => $query->where('users.trainer_id', $trainerId ?: 0),
            default => $query,
        };
    }

    public function count(string $audience, ?int $trainerId = null): int
    {
        return $this->audience($audience, $trainerId)->count();
    }

    /** "{name}" in the text becomes the member's first name. */
    public static function personalise(string $text, User $member): string
    {
        $first = explode(' ', trim($member->name))[0] ?: 'there';

        return str_replace('{name}', $first, $text);
    }

    /**
     * Delivers a scheduled announcement. Safe to call twice: only the call that moves it from "scheduled" to
     * "sending" does the work, and a member is never given the same announcement twice.
     */
    public function send(Broadcast $broadcast): void
    {
        $claimed = Broadcast::query()->whereKey($broadcast->id)->where('status', 'scheduled')
            ->update(['status' => 'sending', 'started_at' => now()]);

        if (! $claimed) {
            return;
        }

        $broadcast->refresh();

        try {
            $this->audience($broadcast->audience, $broadcast->trainer_id)
                ->chunkById(200, function ($members) use ($broadcast) {
                    foreach ($members as $member) {
                        $this->deliver($broadcast, $member);
                    }
                });

            $broadcast->forceFill(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => $broadcast->messages()->count()])->save();
            Audit::record('broadcast.sent', null, "Announcement \"{$broadcast->title}\" reached {$broadcast->recipients_count} members", [], $broadcast->created_by);
        } catch (\Throwable $e) {
            report($e);

            $broadcast->forceFill(['status' => 'failed', 'recipients_count' => $broadcast->messages()->count()])->save();
            Audit::record('broadcast.failed', null, "Announcement \"{$broadcast->title}\" stopped after {$broadcast->recipients_count} members", [], $broadcast->created_by);
        }
    }

    private function deliver(Broadcast $broadcast, User $member): void
    {
        $message = ClientMessage::firstOrCreate(
            ['broadcast_id' => $broadcast->id, 'customer_id' => $member->id],
            [
                'sender_id' => $broadcast->created_by,
                'title' => self::personalise($broadcast->title, $member),
                'body' => self::personalise($broadcast->body, $member),
            ],
        );

        if (! $broadcast->send_email || $message->emailed_at || ! $member->hasVerifiedEmail()) {
            return;
        }

        // A mail problem for one member must not stop the rest, and the inbox copy is already saved.
        try {
            $member->notify(new ClientMessageNotification($message));
            $message->forceFill(['emailed_at' => now()])->saveQuietly();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Stops a scheduled announcement that has not started. Returns false when it is too late. */
    public function cancel(Broadcast $broadcast): bool
    {
        $done = Broadcast::query()->whereKey($broadcast->id)->where('status', 'scheduled')->update(['status' => 'cancelled']) > 0;

        if ($done) {
            Audit::record('broadcast.cancelled', null, "Announcement \"{$broadcast->title}\" was cancelled");
        }

        return $done;
    }
}
