<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\DataRequest;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\User;
use App\Notifications\DataDeletionDeclinedNotification;
use App\Notifications\DataErasedNotification;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The life of a "delete my account" request: the member sends or withdraws it, staff erase or decline.
 */
class DataRequestService
{
    public function __construct(private AccountEraser $eraser)
    {
    }

    /** Only an account that is a member and nothing else can be erased this way: staff records must not vanish. */
    public function canBeErased(User $user): bool
    {
        return $user->getRoleNames()->all() === [RoleName::Customer->value];
    }

    public function submit(User $member, ?string $reason): DataRequest
    {
        if (! $this->canBeErased($member)) {
            throw ValidationException::withMessages(['request' => 'This account has a staff role. Ask a super admin to remove it.']);
        }

        return DB::transaction(function () use ($member, $reason) {
            // So a double click cannot send it twice.
            User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if (DataRequest::waiting()->where('customer_id', $member->id)->exists()) {
                throw ValidationException::withMessages(['request' => 'You have already asked, and the gym has not answered yet.']);
            }

            $request = DataRequest::create(['customer_id' => $member->id, 'reason' => $reason ? trim($reason) : null, 'status' => DataRequest::PENDING]);

            Audit::record('privacy.deletion_requested', $member, "Account #{$member->id} asked to be erased");

            return $request;
        });
    }

    public function withdraw(DataRequest $request): void
    {
        $this->claim($request, DataRequest::WITHDRAWN, ['decided_at' => now()], 'This request has already been answered.');
    }

    public function decline(DataRequest $request, User $staff, string $note): void
    {
        $this->claim($request, DataRequest::DECLINED, ['decided_by' => $staff->id, 'decided_at' => now()], 'This request has already been answered.');
        $request->update(['staff_note' => trim($note)]);

        try {
            $request->customer->notify(new DataDeletionDeclinedNotification($request));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Reasons the account cannot be erased yet.
     *
     * @return array<int, string>
     */
    public function blockers(User $member): array
    {
        $out = [];

        if (! $this->canBeErased($member)) {
            $out[] = 'The account has a staff role.';
        }

        if (MembershipRequest::where('customer_id', $member->id)->where('type', MembershipRequest::REFUND)
            ->whereIn('status', [MembershipRequest::PENDING, MembershipRequest::PROCESSING])->exists()) {
            $out[] = 'A refund request is waiting for an answer. Answer it first.';
        }

        if (Payment::where('customer_id', $member->id)->where('status', Payment::STATUS_PENDING)->where('created_at', '>=', now()->subHour())->exists()) {
            $out[] = 'An online payment was started in the last hour and may still arrive. Try again later.';
        }

        return $out;
    }

    /**
     * Things staff should know before they erase; none of them stops it.
     *
     * @return array<int, string>
     */
    public function warnings(User $member): array
    {
        $out = [];

        if ($this->hasRunningMembership($member)) {
            $out[] = 'A membership is still running or booked. Erasing cancels it, and refunds nothing.';
        }

        $unpaid = Penalty::where('customer_id', $member->id)->where('status', '!=', 'waived')->whereNotNull('amount')->sum('amount');

        if ($unpaid > 0) {
            $out[] = 'There are penalties with fines of '.Money::format($unpaid).' in total. They are deleted: collect anything still owed first.';
        }

        return $out;
    }

    public function hasRunningMembership(User $member): bool
    {
        return $member->memberships()->notCancelled()->where('ends_on', '>=', \App\Models\Membership::today()->toDateString())->exists();
    }

    /** Erases the data. Cannot be undone. */
    public function approve(DataRequest $request, User $staff, bool $endMembership): void
    {
        $member = $request->customer;

        if ($problems = $this->blockers($member)) {
            throw ValidationException::withMessages(['request' => $problems[0]]);
        }

        if (! $endMembership && $this->hasRunningMembership($member)) {
            throw ValidationException::withMessages(['end_membership' => 'Tick the box to confirm the running membership will be cancelled.']);
        }

        // Claimed before anything happens, so two people (or two clicks) cannot both run it.
        $this->claim($request, DataRequest::PROCESSING, [], 'This request has already been answered.');

        $oldName = (string) $member->name;
        $oldEmail = (string) $member->email;
        $hasMoneyRecords = Payment::where('customer_id', $member->id)->whereNotNull('receipt_number')->exists();

        try {
            // The request is marked done in the same transaction as the erase: both happen or neither does.
            $this->eraser->erase($member, $staff, function (array $summary) use ($request, $staff, $oldName, $hasMoneyRecords) {
                $request->refresh()->update([
                    'status' => DataRequest::COMPLETED,
                    'reason' => null,
                    'billing_name' => $hasMoneyRecords ? $oldName : null,
                    'decided_by' => $staff->id,
                    'decided_at' => now(),
                    'summary' => $summary,
                ]);
            });
        } catch (\Throwable $e) {
            DataRequest::whereKey($request->id)->where('status', DataRequest::PROCESSING)->update(['status' => DataRequest::PENDING]);

            throw $e;
        }

        Audit::record('privacy.erased', $member->fresh() ?? $member, "Account #{$member->id} was erased at the member's request");

        // The address is gone from the database; this one message uses the copy taken before.
        try {
            Notification::route('mail', $oldEmail)->notify(new DataErasedNotification());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @param  array<string, mixed>  $extra */
    private function claim(DataRequest $request, string $status, array $extra, string $message): void
    {
        $claimed = DataRequest::whereKey($request->id)->where('status', DataRequest::PENDING)->update(['status' => $status] + $extra);

        if (! $claimed) {
            throw ValidationException::withMessages(['request' => $message]);
        }

        $request->refresh();
    }
}
