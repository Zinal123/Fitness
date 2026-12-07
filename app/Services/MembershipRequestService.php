<?php

namespace App\Services;

use App\Exceptions\FreezeException;
use App\Exceptions\PaymentException;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MembershipRequestDecidedNotification;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member asks to pause or cancel their membership, or for a refund; staff approve or decline.
 * Approving carries it out through the same rules the front desk uses (MembershipFreezeService, RefundService).
 */
class MembershipRequestService
{
    public function __construct(private MembershipFreezeService $freezes, private RefundService $refunds)
    {
    }

    // ---- the member --------------------------------------------------------------------------------------

    /**
     * @param  array{membership_id?: int|null, payment_id?: int|null, starts_on?: string|null, days?: int|null, amount?: float|string|null, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function submit(User $member, string $type, array $data): MembershipRequest
    {
        return DB::transaction(function () use ($member, $type, $data) {
            // Lock the member's row so a double click cannot send the same request twice.
            User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $fields = match ($type) {
                MembershipRequest::PAUSE => $this->pauseFields($member, $data),
                MembershipRequest::CANCEL => $this->cancelFields($member, $data),
                MembershipRequest::REFUND => $this->refundFields($member, $data),
                default => throw ValidationException::withMessages(['type' => 'Unknown request.']),
            };

            $duplicate = MembershipRequest::query()
                ->where('customer_id', $member->id)->where('type', $type)
                ->whereIn('status', [MembershipRequest::PENDING, MembershipRequest::PROCESSING])
                ->when($type === MembershipRequest::REFUND, fn ($q) => $q->where('payment_id', $fields['payment_id']), fn ($q) => $q->where('membership_id', $fields['membership_id']))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['request' => 'You already asked for this and the gym has not answered yet.']);
            }

            $request = MembershipRequest::create($fields + [
                'customer_id' => $member->id,
                'type' => $type,
                'reason' => trim($data['reason']),
                'status' => MembershipRequest::PENDING,
            ]);

            Audit::record('membership_request.sent', $request, "{$request->auditLabel()} was sent ({$type})", [], $member->id);

            return $request;
        });
    }

    public function withdraw(MembershipRequest $request, User $member): void
    {
        abort_unless($request->customer_id === $member->id, 404);

        if (! $this->claim($request, MembershipRequest::WITHDRAWN)) {
            throw ValidationException::withMessages(['request' => 'The gym already handled this request.']);
        }

        Audit::record('membership_request.withdrawn', $request, "{$request->auditLabel()} was withdrawn by the member", [], $member->id);
    }

    // ---- staff -------------------------------------------------------------------------------------------

    /**
     * Carries the request out and marks it approved. If it cannot be done (the rules no longer allow it, or the
     * payment gateway refuses) the request stays waiting and the reason is shown to staff.
     *
     * @param  array{starts_on?: string|null, days?: int|null, amount?: float|string|null, method?: string|null, cancel_membership?: bool, note?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function approve(MembershipRequest $request, User $staff, array $data = []): void
    {
        // Take it first, so two people (or a double click) can never carry out the same request twice.
        if (! $this->claim($request, MembershipRequest::PROCESSING)) {
            throw ValidationException::withMessages(['request' => 'Someone else already handled this request.']);
        }

        try {
            $refundId = match ($request->type) {
                MembershipRequest::PAUSE => $this->doPause($request, $staff, $data),
                MembershipRequest::CANCEL => $this->doCancel($request, $staff),
                MembershipRequest::REFUND => $this->doRefund($request, $staff, $data),
            };
        } catch (FreezeException|PaymentException $e) {
            $this->release($request);

            throw ValidationException::withMessages(['request' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->release($request);

            throw $e;
        }

        $this->finish($request, $staff, MembershipRequest::APPROVED, $data['note'] ?? null, $refundId);
    }

    public function decline(MembershipRequest $request, User $staff, string $note): void
    {
        if (! $this->claim($request, MembershipRequest::PROCESSING)) {
            throw ValidationException::withMessages(['request' => 'Someone else already handled this request.']);
        }

        $this->finish($request, $staff, MembershipRequest::DECLINED, $note, null);
    }

    // ---- what each type needs when it is sent -------------------------------------------------------------

    private function pauseFields(User $member, array $data): array
    {
        $membership = $this->ownMembership($member, $data['membership_id'] ?? null);

        if (empty($data['starts_on']) || empty($data['days'])) {
            throw ValidationException::withMessages(['days' => 'Say from when and for how many days.']);
        }

        try {
            // The same rules the front desk applies, so the member hears about a problem now and not after waiting.
            $this->freezes->assertCanFreeze($membership, Carbon::parse($data['starts_on'])->startOfDay(), (int) $data['days']);
        } catch (FreezeException $e) {
            throw ValidationException::withMessages(['days' => $e->getMessage()]);
        }

        return ['membership_id' => $membership->id, 'starts_on' => Carbon::parse($data['starts_on'])->toDateString(), 'days' => (int) $data['days']];
    }

    private function cancelFields(User $member, array $data): array
    {
        $membership = $this->ownMembership($member, $data['membership_id'] ?? null);

        if ($membership->cancelled_at !== null || $membership->ends_on->lt(Membership::today())) {
            throw ValidationException::withMessages(['request' => 'This membership has already ended.']);
        }

        return ['membership_id' => $membership->id];
    }

    private function refundFields(User $member, array $data): array
    {
        $payment = Payment::query()->where('customer_id', $member->id)->find($data['payment_id'] ?? 0);

        if (! $payment) {
            throw ValidationException::withMessages(['payment_id' => 'Choose one of your payments.']);
        }

        $left = $payment->refundable_amount;

        if ($left <= 0) {
            throw ValidationException::withMessages(['payment_id' => 'There is nothing left to refund on that payment.']);
        }

        $amount = isset($data['amount']) && $data['amount'] !== '' ? round((float) $data['amount'], 2) : null;

        if ($amount !== null && $amount > $left) {
            throw ValidationException::withMessages(['amount' => 'At most '.Money::format($left).' can be refunded on that payment.']);
        }

        return ['payment_id' => $payment->id, 'membership_id' => $payment->membership_id, 'amount' => $amount];
    }

    private function ownMembership(User $member, mixed $id): Membership
    {
        $membership = Membership::query()->where('customer_id', $member->id)->find((int) $id);

        if (! $membership) {
            throw ValidationException::withMessages(['membership_id' => 'Choose one of your memberships.']);
        }

        return $membership;
    }

    // ---- carrying out ------------------------------------------------------------------------------------

    private function doPause(MembershipRequest $request, User $staff, array $data): ?int
    {
        $membership = $request->membership ?? throw new FreezeException('That membership no longer exists.');

        $this->freezes->freeze(
            $membership,
            $data['starts_on'] ?? $request->starts_on,
            (int) ($data['days'] ?? $request->days),
            // The member's own words stay (encrypted) on the request; the freeze only says where it came from.
            'Asked for by the member',
            $staff,
        );

        return null;
    }

    private function doCancel(MembershipRequest $request, User $staff): ?int
    {
        DB::transaction(function () use ($request, $staff) {
            $membership = Membership::query()->whereKey($request->membership_id)->lockForUpdate()->first();

            if (! $membership) {
                throw new PaymentException('That membership no longer exists.');
            }

            if ($membership->cancelled_at !== null) {
                throw new PaymentException('That membership is already cancelled. Decline the request and say so.');
            }

            if ($membership->ends_on->lt(Membership::today())) {
                throw new PaymentException('That membership has already ended. Decline the request and say so.');
            }

            $membership->update(['cancelled_at' => now()]);

            Audit::record('membership.cancelled', $membership, "Membership #{$membership->id} cancelled at the member's request", [], $staff->id);
        });

        return null;
    }

    private function doRefund(MembershipRequest $request, User $staff, array $data): ?int
    {
        $payment = $request->payment ?? throw new PaymentException('That payment no longer exists.');
        $amount = isset($data['amount']) && $data['amount'] !== '' ? (float) $data['amount'] : (float) ($request->amount ?? $payment->refundable_amount);

        return $this->refunds->refund($payment, $amount, $data['method'] ?? null, 'Asked for by the member', (bool) ($data['cancel_membership'] ?? false), $staff)->id;
    }

    // ---- state -------------------------------------------------------------------------------------------

    /** Moves a request on from "pending", only if it is still pending. */
    private function claim(MembershipRequest $request, string $to): bool
    {
        $changed = MembershipRequest::query()->whereKey($request->id)->where('status', MembershipRequest::PENDING)->update(['status' => $to, 'updated_at' => now()]);

        if ($changed === 1) {
            $request->status = $to;
            $request->syncOriginalAttribute('status');
        }

        return $changed === 1;
    }

    /** Nothing was done: it waits again. */
    private function release(MembershipRequest $request): void
    {
        MembershipRequest::query()->whereKey($request->id)->where('status', MembershipRequest::PROCESSING)->update(['status' => MembershipRequest::PENDING]);
        $request->status = MembershipRequest::PENDING;
        $request->syncOriginalAttribute('status');
    }

    private function finish(MembershipRequest $request, User $staff, string $status, ?string $note, ?int $refundId): void
    {
        $note = trim((string) $note);

        $request->forceFill([
            'status' => $status,
            'decided_by' => $staff->id,
            'decided_at' => now(),
            'staff_note' => $note === '' ? null : $note,
            'refund_id' => $refundId,
        ])->saveQuietly();

        Audit::record("membership_request.{$status}", $request, "{$request->auditLabel()} was {$status}", [], $staff->id);

        // What was done stays done even if the mail fails.
        try {
            $request->customer->notify(new MembershipRequestDecidedNotification($request));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
