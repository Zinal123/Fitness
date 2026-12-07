<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Manager override of the automatic expiry: move a membership's last day later, with a reason that is kept.
 * Routes are guarded by "can:extend,membership".
 */
class MembershipExtendController extends Controller
{
    /** The furthest a single extension may reach past the current last day. */
    private const MAX_DAYS = 365;

    public function create(Membership $membership): View
    {
        abort_if($membership->cancelled_at !== null, 404);

        return view('admin.memberships.extend', ['membership' => $membership->load(['customer', 'plan'])]);
    }

    public function store(Request $request, Membership $membership): RedirectResponse
    {
        abort_if($membership->cancelled_at !== null, 404);

        $current = $membership->ends_on;

        $data = $request->validate([
            'ends_on' => ['required', 'date', 'after:'.$current->toDateString(), 'before_or_equal:'.$current->copy()->addDays(self::MAX_DAYS)->toDateString()],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'ends_on.after' => 'The new last day must be after the current one ('.$current->format('d M Y').').',
            'ends_on.before_or_equal' => 'You can extend by at most '.self::MAX_DAYS.' days at a time.',
        ]);

        $new = Carbon::parse($data['ends_on']);

        // The extra days must be free: the member may already have the next membership lined up.
        $clash = Membership::overlapping($membership->customer_id, $current->copy()->addDay(), $new, $membership->id)->with('plan')->first();

        if ($clash) {
            return back()->withInput()->withErrors(['ends_on' => "That runs into the {$clash->plan->name} membership ({$clash->starts_on->format('d M Y')} – {$clash->ends_on->format('d M Y')}). Pick an earlier day."]);
        }

        $membership->update(['ends_on' => $new]);
        $membership->load('customer');

        Audit::record(
            'membership.extended',
            $membership,
            "Membership #{$membership->id} of {$membership->customer->name} extended from {$current->format('d M Y')} to {$new->format('d M Y')}: {$data['reason']}",
            ['ends_on' => [$current->toDateString(), $new->toDateString()], 'reason' => [null, $data['reason']]],
        );

        return redirect()
            ->route('admin.memberships.index', ['search' => $membership->customer->email])
            ->with('success', "Membership of {$membership->customer->name} now ends on {$new->format('d M Y')}.");
    }
}
