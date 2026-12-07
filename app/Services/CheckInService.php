<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\CheckInException;
use App\Models\Attendance;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * The front-desk rules for letting a member in.
 *
 *  - only customers can be checked in;
 *  - nobody can be checked in twice while still inside;
 *  - they need a running membership and an active account;
 *  - staff holding "attendance.override" may admit someone anyway, but must give a reason, which is recorded.
 */
class CheckInService
{
    /**
     * @throws CheckInException
     */
    public function checkIn(User $customer, User $staff, bool $override = false, ?string $reason = null): Attendance
    {
        return DB::transaction(function () use ($customer, $staff, $override, $reason) {
            // Lock the customer's row so two desks clicking at once cannot both succeed.
            $customer = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if (! $customer->hasRole(RoleName::Customer->value)) {
                throw new CheckInException("{$customer->name} is not a customer.");
            }

            $inside = Attendance::inside()->where('customer_id', $customer->id)->latest('checked_in_at')->first();

            if ($inside) {
                throw new CheckInException("{$customer->name} is already inside (checked in at {$inside->checked_in_at->format('H:i')}).");
            }

            $membership = $this->runningMembership($customer);
            $problem = $this->problem($customer, $membership);

            if ($problem !== null) {
                if (! $override) {
                    throw new CheckInException($problem, overridable: $staff->can('attendance.override'));
                }

                if (! $staff->can('attendance.override')) {
                    throw new CheckInException("{$problem} You do not have permission to admit members without a valid membership.");
                }

                if (mb_strlen(trim((string) $reason)) < 3) {
                    throw new CheckInException('Please give a reason for admitting this member without a valid membership.', overridable: true);
                }
            }

            $visit = Attendance::create([
                'customer_id' => $customer->id,
                'membership_id' => $membership?->id,
                'checked_in_by' => $staff->id,
                'checked_in_at' => now(),
                'was_override' => $problem !== null,
                'override_reason' => $problem !== null ? trim((string) $reason) : null,
            ]);

            // Letting someone in without a valid membership is money-relevant: keep a permanent record of who and why.
            if ($problem !== null) {
                Audit::record('attendance.override', $visit, "{$staff->name} admitted {$customer->name} without a valid membership ({$problem})", ['reason' => [null, $visit->override_reason]], $staff->id);
            }

            return $visit;
        });
    }

    /** The membership running today, else the one that just ended and is still inside its plan's grace period. */
    public function runningMembership(User $customer): ?Membership
    {
        return $customer->memberships()->with('plan')->active()->latest('ends_on')->first()
            ?? $this->graceMembership($customer);
    }

    /**
     * A membership that ended up to "grace days" ago (set on the plan): the desk keeps admitting the member
     * while they sort out the renewal. The membership still shows as expired everywhere else.
     */
    public function graceMembership(User $customer): ?Membership
    {
        $last = $customer->memberships()->with('plan')->notCancelled()
            ->where('ends_on', '<', Membership::today()->toDateString())
            ->latest('ends_on')->first();

        if (! $last || $last->plan->grace_days < 1) {
            return null;
        }

        return $last->ends_on->copy()->addDays($last->plan->grace_days)->gte(Membership::today()) ? $last : null;
    }

    /**
     * Why this customer should not be admitted, or null if they are fine.
     */
    public function problem(User $customer, ?Membership $running = null): ?string
    {
        $running ??= $this->runningMembership($customer);

        if (! $customer->is_active) {
            return 'This account has been deactivated.';
        }

        if ($running) {
            return null;
        }

        $frozen = $customer->memberships()->frozen()->with('freezes')->first();

        if ($frozen) {
            return 'Membership is frozen until '.$frozen->runningFreeze()->ends_on->format('d M Y').'.';
        }

        $upcoming = $customer->memberships()->upcoming()->oldest('starts_on')->first();

        if ($upcoming) {
            return 'Membership has not started yet (starts '.$upcoming->starts_on->format('d M Y').').';
        }

        $last = $customer->memberships()->notCancelled()->latest('ends_on')->first();

        if ($last) {
            return 'Membership expired on '.$last->ends_on->format('d M Y').'.';
        }

        $cancelled = $customer->memberships()->cancelled()->exists();

        return $cancelled ? 'Membership was cancelled.' : 'No membership.';
    }
}
