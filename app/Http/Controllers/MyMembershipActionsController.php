<?php

namespace App\Http\Controllers;

use App\Exceptions\TrialException;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Services\PaymentService;
use App\Services\TrialService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Customer portal: things a member does to their own membership besides paying.
 * Routes are guarded by "can:my_membership.trial" / "can:my_membership.auto_renew".
 */
class MyMembershipActionsController extends Controller
{
    /** Take the free trial a plan offers (once, for people who never had a membership). */
    public function startTrial(Request $request, TrialService $trials): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']]);

        $plan = MembershipPlan::active()->find($data['plan_id']);

        if (! $plan) {
            return redirect()->route('my-membership')->withErrors(['trial' => 'That plan is no longer available.']);
        }

        try {
            $membership = $trials->start($request->user(), $plan);
        } catch (TrialException $e) {
            return redirect()->route('my-membership')->withErrors(['trial' => $e->getMessage()]);
        }

        return redirect()->route('my-membership')->with('success', "Your free trial has started. Enjoy training until {$membership->ends_on->format('l, d M Y')}.");
    }

    /** Switch the renewal-link emails on or off for one of my memberships. */
    public function autoRenew(Request $request, Membership $membership, PaymentService $payments): RedirectResponse
    {
        // Someone else's membership simply does not exist for this customer.
        abort_unless($membership->customer_id === $request->user()->id, 404);

        $data = $request->validate(['auto_renew' => ['required', 'boolean']]);
        $on = (bool) $data['auto_renew'];

        if (! in_array($membership->status, ['active', 'frozen', 'upcoming'], true)) {
            return back()->withErrors(['auto_renew' => 'Auto-renew can only be changed on a membership that has not ended.']);
        }

        if ($on && ! $payments->onlinePaymentsEnabled()) {
            return back()->withErrors(['auto_renew' => 'Auto-renew needs online payments, which are not available. Please renew at the front desk.']);
        }

        if ($membership->auto_renew !== $on) {
            $membership->update(['auto_renew' => $on]);

            Audit::record('membership.auto_renew', $membership, "{$request->user()->name} turned auto-renew ".($on ? 'on' : 'off')." for membership #{$membership->id}");
        }

        return back()->with('success', $on ? 'Auto-renew is on. We will email you a ready-to-pay renewal link before it ends.' : 'Auto-renew is off.');
    }
}
