<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Services\MembershipRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customer portal: ask the gym to pause or cancel my membership, or to refund a payment. Only ever about my own.
 * Open to a member whose membership ended too (they may still ask for a refund).
 */
class MyMembershipRequestController extends Controller
{
    public function __construct(private MembershipRequestService $requests)
    {
    }

    public function index(Request $request): View
    {
        $me = $request->user();

        // Memberships that can still be paused or cancelled: not cancelled and not over.
        $live = $me->memberships()->with(['plan', 'freezes'])->notCancelled()
            ->where('ends_on', '>=', Membership::today()->toDateString())->orderBy('starts_on')->get();

        $refundable = Payment::paid()->with(['plan', 'refunds'])->where('customer_id', $me->id)
            ->latest('paid_at')->latest('id')->limit(24)->get()
            ->filter(fn (Payment $p) => $p->refundable_amount > 0)->values();

        return view('my-membership-requests', [
            'memberships' => $live,
            'payments' => $refundable,
            'mine' => MembershipRequest::query()->with(['membership.plan', 'payment', 'refund'])
                ->where('customer_id', $me->id)->latest()->latest('id')->limit(50)->get(),
            'canAsk' => $me->can('my_membership.request'),
            'freezeDaysTotal' => (int) config('gym.freeze.max_days_total'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MembershipRequest::TYPES))],
            'membership_id' => ['nullable', 'integer'],
            'payment_id' => ['nullable', 'integer'],
            'starts_on' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'between:1,365'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], ['reason.required' => 'Tell the gym why.']);

        $this->requests->submit($request->user(), $data['type'], $data);

        return redirect()->route('my-membership.requests')->with('success', 'Your request was sent. The gym will answer here and by email. Nothing changes until it is approved.');
    }

    public function withdraw(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        abort_unless($membershipRequest->customer_id === $request->user()->id, 404);

        $this->requests->withdraw($membershipRequest, $request->user());

        return redirect()->route('my-membership.requests')->with('success', 'Your request was withdrawn.');
    }
}
