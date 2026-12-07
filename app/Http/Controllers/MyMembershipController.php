<?php

namespace App\Http\Controllers;

use App\Models\MembershipPlan;
use App\Services\PaymentService;
use App\Services\TrialService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: my own membership. Renewing/buying can be done online (when Razorpay is set up) or at the front desk.
 */
class MyMembershipController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments, TrialService $trials): View
    {
        $user = $request->user();
        $current = $user->currentMembership();
        $nothingComingUp = ! $current || ! in_array($current->status, ['active', 'upcoming', 'frozen'], true);

        // Online payment works when the gym has set it up and the member has nothing running, or is in the last days of it.
        $canPayOnline = $user->can('my_payments.pay') && $payments->purchaseBlocker($user) === null;

        return view('my-membership', [
            'current' => $current,
            'history' => $user->memberships()->with(['plan', 'freezes'])->orderByDesc('starts_on')->get(),
            // Show the price list when there is nothing running or coming up, or when the member can renew online.
            'plans' => ($nothingComingUp || $canPayOnline)
                ? MembershipPlan::active()->orderBy('price')->get()
                : collect(),
            'canPayOnline' => $canPayOnline,
            // New members may try a plan for free, once.
            'trialPlans' => $user->can('my_membership.trial') && $trials->blocker($user) === null ? $trials->plans() : collect(),
            // Auto-renew sends a payment link by email, so it needs online payments to be set up.
            'canAutoRenew' => $user->can('my_membership.auto_renew') && $payments->onlinePaymentsEnabled(),
        ]);
    }
}
