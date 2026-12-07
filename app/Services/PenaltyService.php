<?php

namespace App\Services;

use App\Models\GymRule;
use App\Models\Penalty;
use App\Models\User;
use App\Notifications\PenaltyIssuedNotification;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Issuing a penalty (with an optional proof file kept on the private disk), the member's acknowledgement, and waiving.
 */
class PenaltyService
{
    /**
     * @param  array{rule_id?: int|null, reason: string, amount?: float|int|string|null}  $data
     */
    public function issue(User $member, User $by, array $data, ?UploadedFile $proof = null): Penalty
    {
        $rule = ! empty($data['rule_id']) ? GymRule::find($data['rule_id']) : null;

        $penalty = Penalty::create([
            'customer_id' => $member->id,
            'rule_id' => $rule?->id,
            'rule_title' => $rule?->title,
            'issued_by' => $by->id,
            'reason' => trim($data['reason']),
            'amount' => isset($data['amount']) && $data['amount'] !== '' ? $data['amount'] : null,
            'proof_path' => $proof?->storeAs('penalties/'.$member->id, bin2hex(random_bytes(16)).'.'.strtolower($proof->getClientOriginalExtension() ?: 'bin'), Penalty::PROOF_DISK),
            'status' => Penalty::ISSUED,
        ]);

        Audit::record('penalty.issued', $penalty, "{$penalty->auditLabel()} was issued", [], $by->id);

        // The penalty is saved; a mail problem must not undo it.
        try {
            $member->notify(new PenaltyIssuedNotification($penalty));
        } catch (\Throwable $e) {
            report($e);
        }

        return $penalty;
    }

    /** The member says they have read it (and may answer). Only their own, only once, never after a waiver. */
    public function acknowledge(Penalty $penalty, User $member, ?string $response): void
    {
        if ($penalty->customer_id !== $member->id) {
            abort(404);
        }

        if (! $penalty->awaitsMember()) {
            throw ValidationException::withMessages(['penalty' => $penalty->status === Penalty::WAIVED ? 'This penalty was waived, there is nothing to acknowledge.' : 'You already acknowledged this penalty.']);
        }

        $penalty->forceFill([
            'status' => Penalty::ACKNOWLEDGED,
            'acknowledged_at' => now(),
            'member_response' => $response !== null && trim($response) !== '' ? trim($response) : null,
        ])->saveQuietly();

        Audit::record('penalty.acknowledged', $penalty, "{$penalty->auditLabel()} was acknowledged by the member", [], $member->id);
    }

    /** Staff cancel a penalty (a mistake, or forgiven). The reason is kept. */
    public function waive(Penalty $penalty, User $by, string $reason): void
    {
        if ($penalty->status === Penalty::WAIVED) {
            throw ValidationException::withMessages(['penalty' => 'This penalty is already waived.']);
        }

        $penalty->forceFill([
            'status' => Penalty::WAIVED,
            'waived_at' => now(),
            'waived_by' => $by->id,
            'waive_reason' => trim($reason),
        ])->saveQuietly();

        Audit::record('penalty.waived', $penalty, "{$penalty->auditLabel()} was waived", [], $by->id);
    }
}
