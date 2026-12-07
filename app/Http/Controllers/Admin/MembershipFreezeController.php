<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\FreezeException;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Services\MembershipFreezeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Front desk: pause a membership (and end a pause early). Rules live in MembershipFreezeService.
 */
class MembershipFreezeController extends Controller
{
    public function __construct(private MembershipFreezeService $freezes)
    {
    }

    public function create(Membership $membership): View
    {
        $membership->load(['customer', 'plan', 'freezes']);

        return view('admin.memberships.freeze', [
            'membership' => $membership,
            'daysLeft' => max(0, (int) config('gym.freeze.max_days_total') - $membership->frozenDaysTotal()),
        ]);
    }

    public function store(Request $request, Membership $membership): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $freeze = $this->freezes->freeze($membership, $data['starts_on'], (int) $data['days'], $data['reason'] ?? null, $request->user());
        } catch (FreezeException $e) {
            return back()->withInput()->withErrors(['days' => $e->getMessage()]);
        }

        $membership->refresh()->load('customer');

        return redirect()
            ->route('admin.memberships.index', ['search' => $membership->customer->email])
            ->with('success', "Membership of {$membership->customer->name} frozen from {$freeze->starts_on->format('d M')} to {$freeze->ends_on->format('d M Y')}. It now ends on {$membership->ends_on->format('d M Y')}.");
    }

    public function destroy(Request $request, Membership $membership, MembershipFreeze $freeze): RedirectResponse
    {
        try {
            $this->freezes->release($freeze, $request->user());
        } catch (FreezeException $e) {
            return back()->withErrors(['freeze' => $e->getMessage()]);
        }

        $membership->refresh()->load('customer');

        return redirect()
            ->route('admin.memberships.index', ['search' => $membership->customer->email])
            ->with('success', "Freeze ended. {$membership->customer->name}'s membership now ends on {$membership->ends_on->format('d M Y')}.");
    }
}
