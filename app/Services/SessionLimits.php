<?php

namespace App\Services;

use App\Models\Attendance;
use App\Notifications\SessionLimitNotification;
use App\Support\Audit;

/**
 * The limit on how long one visit may last (2 hours by default): warn the member shortly before it, and close the visit at the limit.
 * Run every few minutes by the scheduler (gym:enforce-session-limits). Safe to run as often as you like: each visit is warned once.
 */
class SessionLimits
{
    public const REASON_LIMIT = 'session_limit';

    public const REASON_LEFT_AREA = 'left_area';

    /** @var array<string, string> checkout_reason => label for the desk */
    public const REASONS = [
        self::REASON_LIMIT => 'closed at the session limit',
        self::REASON_LEFT_AREA => 'left the gym area',
    ];

    public function __construct(private GymSettings $settings)
    {
    }

    /** 0 means there is no limit. */
    public function limitMinutes(): int
    {
        return max(0, (int) $this->settings->get('session.limit_minutes'));
    }

    /**
     * @return array{warned: int, closed: int}
     */
    public function enforce(bool $dryRun = false): array
    {
        $limit = $this->limitMinutes();
        $result = ['warned' => 0, 'closed' => 0];

        if ($limit === 0) {
            return $result;
        }

        $alertAt = max(0, $limit - max(0, (int) $this->settings->get('session.alert_minutes')));
        $autoClose = (bool) $this->settings->get('session.auto_checkout');

        // Only visits that still count as "inside" (see max_visit_hours): old forgotten ones are history, left as they are.
        $visits = Attendance::inside()->with('customer')->get();

        foreach ($visits as $visit) {
            $minutes = (int) $visit->checked_in_at->diffInMinutes(now());

            if ($minutes >= $limit && $autoClose) {
                if (! $dryRun) {
                    $this->close($visit, $visit->checked_in_at->copy()->addMinutes($limit), self::REASON_LIMIT);
                    $this->tell($visit, 'ended', $limit);
                }
                $result['closed']++;
            } elseif ($minutes >= $alertAt && $visit->limit_alerted_at === null) {
                if (! $dryRun) {
                    $visit->forceFill(['limit_alerted_at' => now()])->save();
                    $this->tell($visit, $minutes >= $limit ? 'over' : 'soon', $limit);
                }
                $result['warned']++;
            }
        }

        return $result;
    }

    /** Ends a visit on the system's behalf and says why. */
    public function close(Attendance $visit, \DateTimeInterface $at, string $reason): void
    {
        $visit->forceFill(['checked_out_at' => $at, 'checkout_reason' => $reason])->save();

        Audit::record('attendance.auto_checkout', $visit, "Visit of customer #{$visit->customer_id} was ".self::REASONS[$reason], [], $visit->customer_id);
    }

    /** A mail problem must not stop the other visits being handled. */
    private function tell(Attendance $visit, string $event, int $limit): void
    {
        $member = $visit->customer;

        if (! $member || ! $member->is_active || ! $member->hasVerifiedEmail()) {
            return;
        }

        try {
            $member->notify(new SessionLimitNotification($visit, $event, $limit));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
