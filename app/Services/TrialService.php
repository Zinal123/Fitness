<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\TrialException;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Free trials: a new member may try a plan that offers trial days, once. Started by the member or by staff.
 */
class TrialService
{
    /** Why this customer cannot take a trial, or null if they can. Trials are for people who never had a membership. */
    public function blocker(User $customer): ?string
    {
        if (! $customer->hasRole(RoleName::Customer->value)) {
            return 'Free trials are for customers.';
        }

        if (! $customer->is_active) {
            return 'This account is not active.';
        }

        if ($customer->memberships()->exists()) {
            return 'Free trials are for new members. This member has had a membership before.';
        }

        return null;
    }

    /** Plans a new member may try, cheapest first. */
    public function plans()
    {
        return MembershipPlan::active()->where('trial_days', '>', 0)->orderBy('price')->get();
    }

    /**
     * @throws TrialException
     */
    public function start(User $customer, MembershipPlan $plan, ?User $staff = null, Carbon|string|null $startsOn = null): Membership
    {
        if (! $plan->is_active || $plan->trial_days < 1) {
            throw new TrialException('That plan does not offer a free trial.');
        }

        return DB::transaction(function () use ($customer, $plan, $staff, $startsOn) {
            // Lock the person so a double click cannot start two trials.
            $customer = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($problem = $this->blocker($customer)) {
                throw new TrialException($problem);
            }

            $start = $startsOn ? Carbon::parse($startsOn)->startOfDay() : Membership::today();

            if ($start->lt(Membership::today())) {
                throw new TrialException('A trial cannot start in the past.');
            }

            $membership = Membership::create([
                'customer_id' => $customer->id,
                'plan_id' => $plan->id,
                'created_by' => $staff?->id,
                'starts_on' => $start,
                'ends_on' => $start->copy()->addDays($plan->trial_days - 1),
                'amount_paid' => 0,
                'payment_method' => 'other',
                'is_trial' => true,
                'notes' => 'Free trial',
            ]);

            Audit::record('membership.trial_started', $membership, "{$customer->name} started a {$plan->trial_days}-day free trial of {$plan->name}".($staff ? " (set up by {$staff->name})" : ''), [], $staff?->id ?? $customer->id);

            return $membership;
        });
    }
}
