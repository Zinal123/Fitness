<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\KycDecisionNotification;
use App\Support\Audit;
use Illuminate\Validation\ValidationException;

/**
 * Sign-up approval: a new member is "pending" until staff approve or reject them (with a reason).
 * A rejected member can fix their details and send themselves back to "pending".
 */
class KycService
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** What a brand-new public sign-up starts as. */
    public static function initialStatus(): string
    {
        return config('gym.kyc.required') ? self::PENDING : self::APPROVED;
    }

    /** Approves a pending or rejected member (clears any earlier rejection). */
    public function approve(User $member, User $reviewer): void
    {
        $this->mustBe($member, [self::PENDING, self::REJECTED], 'This member is already approved.');
        $this->mustHaveDetails($member, 'The member has not finished their sign-up details yet. Missing: ');

        $member->forceFill([
            'kyc_status' => self::APPROVED,
            'kyc_reviewed_at' => now(),
            'kyc_reviewed_by' => $reviewer->id,
            'kyc_rejection_reason' => null,
        ])->saveQuietly();

        Audit::record('kyc.approved', $member, "{$member->auditLabel()} was approved");
        $this->tell($member);
    }

    /** Rejects a pending member; the reason is shown to them. */
    public function reject(User $member, User $reviewer, string $reason): void
    {
        $this->mustBe($member, [self::PENDING], 'Only a member who is waiting for approval can be rejected.');

        $reason = trim($reason);

        $member->forceFill([
            'kyc_status' => self::REJECTED,
            'kyc_reviewed_at' => now(),
            'kyc_reviewed_by' => $reviewer->id,
            'kyc_rejection_reason' => $reason,
        ])->saveQuietly();

        Audit::record('kyc.rejected', $member, "{$member->auditLabel()} was rejected: {$reason}", ['reason' => [null, $reason]]);
        $this->tell($member);
    }

    /** A rejected member asks for another look after fixing their details. */
    public function resubmit(User $member): void
    {
        $this->mustBe($member, [self::REJECTED], 'Only a rejected sign-up can be sent for review again.');
        $this->mustHaveDetails($member, 'Finish your sign-up details first. Missing: ');

        $member->forceFill([
            'kyc_status' => self::PENDING,
            'kyc_submitted_at' => now(),
            'kyc_reviewed_at' => null,
            'kyc_reviewed_by' => null,
            'kyc_rejection_reason' => null,
        ])->saveQuietly();

        Audit::record('kyc.resubmitted', $member, "{$member->auditLabel()} sent the sign-up for review again", [], $member->id);
    }

    /** Unless the gym switched it off, nobody is approved (or sent for review again) without their sign-up details. */
    private function mustHaveDetails(User $member, string $message): void
    {
        if (! KycDetailsService::required()) {
            return;
        }

        $missing = $member->kycDetail?->missing() ?? (new \App\Models\KycDetail)->missing();

        if ($missing !== []) {
            throw ValidationException::withMessages(['kyc' => $message.implode(', ', $missing).'.']);
        }
    }

    /** @param  array<int, string>  $allowed */
    private function mustBe(User $member, array $allowed, string $message): void
    {
        if (! in_array($member->kyc_status, $allowed, true)) {
            throw ValidationException::withMessages(['kyc' => $message]);
        }
    }

    /** The email must never undo a decision that is already saved. */
    private function tell(User $member): void
    {
        try {
            $member->notify(new KycDecisionNotification($member->kyc_status, $member->kyc_rejection_reason));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
