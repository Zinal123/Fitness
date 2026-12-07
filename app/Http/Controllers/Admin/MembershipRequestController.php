<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Services\MembershipRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff queue of members' requests to pause or cancel a membership, or to be refunded.
 * Routes are guarded by "can:membership_requests.view" / "can:membership_requests.decide". Approving also needs the
 * permission for the thing being done (freeze, edit membership, refund), so deciding cannot widen anyone's powers.
 */
class MembershipRequestController extends Controller
{
    public function __construct(private MembershipRequestService $requests)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['waiting', 'done'])],
            'type' => ['nullable', Rule::in(array_keys(MembershipRequest::TYPES))],
        ]);

        $tab = $filters['tab'] ?? 'waiting';

        $list = MembershipRequest::query()
            ->with(['customer:id,name,email,phone', 'membership.plan', 'membership.freezes', 'payment.plan', 'payment.refunds', 'decider:id,name', 'refund'])
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when(
                $tab === 'waiting',
                // oldest first: whoever has waited longest is at the top
                fn (Builder $q) => $q->whereIn('status', [MembershipRequest::PENDING, MembershipRequest::PROCESSING])->oldest()->oldest('id'),
                fn (Builder $q) => $q->whereNotIn('status', [MembershipRequest::PENDING, MembershipRequest::PROCESSING])->latest('updated_at')->latest('id'),
            )
            ->paginate(10)->withQueryString();

        return view('admin.membership-requests.index', [
            'requests' => $list,
            'tab' => $tab,
            'types' => MembershipRequest::TYPES,
            'waiting' => MembershipRequest::pending()->count(),
        ]);
    }

    public function approve(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $this->mayCarryOut($request, $membershipRequest);

        $needsMethod = $membershipRequest->type === MembershipRequest::REFUND && $membershipRequest->payment && ! $membershipRequest->payment->isOnline();

        $data = $request->validate([
            'starts_on' => [Rule::requiredIf($membershipRequest->type === MembershipRequest::PAUSE), 'nullable', 'date'],
            'days' => [Rule::requiredIf($membershipRequest->type === MembershipRequest::PAUSE), 'nullable', 'integer', 'between:1,365'],
            'amount' => [Rule::requiredIf($membershipRequest->type === MembershipRequest::REFUND), 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'method' => [Rule::requiredIf($needsMethod), 'nullable', Rule::in(array_keys(Membership::PAYMENT_METHODS))],
            'cancel_membership' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['method.required' => 'Choose how the money was paid back.']);

        $this->requests->approve($membershipRequest, $request->user(), ['cancel_membership' => $request->boolean('cancel_membership')] + $data);

        return redirect()->route('admin.membership-requests.index')->with('success', 'Approved and done. The member was emailed.');
    }

    public function decline(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']], ['note.required' => 'Tell the member why it is declined.']);

        $this->requests->decline($membershipRequest, $request->user(), $data['note']);

        return redirect()->route('admin.membership-requests.index')->with('success', 'Declined. The member was emailed your note.');
    }

    /** Approving does the thing, so the person needs the same permission as doing it from the usual screen. */
    private function mayCarryOut(Request $request, MembershipRequest $membershipRequest): void
    {
        $permission = match ($membershipRequest->type) {
            MembershipRequest::PAUSE => 'memberships.freeze',
            MembershipRequest::CANCEL => 'memberships.edit',
            default => 'payments.refund',
        };

        abort_unless($request->user()->can($permission), 403, "Approving this needs the permission {$permission}.");
    }
}
