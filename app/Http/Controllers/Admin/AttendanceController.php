<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Exceptions\CheckInException;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Membership;
use App\Models\User;
use App\Services\CheckInService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Front desk: check members in and out, see who is inside, review a day's visits.
 * Every route is guarded by "can:attendance.*" middleware (see routes/web.php).
 */
class AttendanceController extends Controller
{
    public function index(Request $request, CheckInService $desk): View
    {
        $date = $this->dateFrom($request->query('date'));
        $search = trim((string) $request->query('search'));
        $canCheckIn = $request->user()->can('attendance.create');

        // Desk search: find the member standing in front of you.
        $matches = collect();

        if ($canCheckIn && $search !== '') {
            $matches = User::query()
                ->role(RoleName::Customer->value)
                ->search($search)
                ->orderBy('name')
                ->limit(8)
                ->get();
        }

        $ids = $matches->pluck('id');
        $membershipByCustomer = Membership::active()->with('plan')->whereIn('customer_id', $ids)->get()->keyBy('customer_id');

        // Someone whose membership just ended may still be inside the plan's grace period.
        foreach ($matches->whereNotIn('id', $membershipByCustomer->keys()) as $customer) {
            if ($grace = $desk->graceMembership($customer)) {
                $membershipByCustomer->put($customer->id, $grace);
            }
        }
        $insideByCustomer = Attendance::inside()->whereIn('customer_id', $ids)->get()->keyBy('customer_id');

        $inside = Attendance::inside()->with(['customer', 'membership.plan'])->orderBy('checked_in_at')->get();

        $visits = Attendance::query()
            ->with(['customer', 'staff'])
            ->onDate($date)
            ->latest('checked_in_at')
            ->paginate(20)
            ->withQueryString();

        $onDate = Attendance::onDate($date);

        return view('admin.attendance.index', [
            'date' => $date,
            'search' => $search,
            'matches' => $matches,
            'problems' => $matches->mapWithKeys(fn (User $c) => [$c->id => $desk->problem($c, $membershipByCustomer->get($c->id))]),
            'membershipByCustomer' => $membershipByCustomer,
            'insideByCustomer' => $insideByCustomer,
            'inside' => $inside,
            'visits' => $visits,
            'totals' => [
                'visits' => (clone $onDate)->count(),
                'members' => (clone $onDate)->distinct('customer_id')->count('customer_id'),
                'overrides' => (clone $onDate)->where('was_override', true)->count(),
            ],
            'canCheckIn' => $canCheckIn,
        ]);
    }

    public function checkIn(Request $request, CheckInService $desk): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:users,id'],
            'override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:200'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $customer = User::findOrFail($data['customer_id']);

        try {
            $visit = $desk->checkIn($customer, $request->user(), (bool) ($data['override'] ?? false), $data['override_reason'] ?? null);
        } catch (CheckInException $e) {
            // Stay on the same search so the desk can fix it (e.g. add a reason) without retyping.
            return redirect()
                ->route('admin.attendance.index', array_filter(['search' => $data['search'] ?? null]))
                ->with('error', $e->getMessage())
                ->with('override_for', $e->overridable ? $customer->id : null);
        }

        $visit->load('membership.plan');
        $left = $visit->membership ? ' '.$visit->membership->plan->name.', '.$visit->membership->days_left.' '.str('day')->plural($visit->membership->days_left).' left.' : '';

        return redirect()
            ->route('admin.attendance.index')
            ->with('success', "{$customer->name} checked in at {$visit->checked_in_at->format('H:i')}.{$left}".($visit->was_override ? ' (admitted by override)' : ''));
    }

    public function checkOut(Attendance $attendance): RedirectResponse
    {
        if ($attendance->checked_out_at === null) {
            $attendance->update(['checked_out_at' => now()]);
        }

        return back()->with('success', "{$attendance->customer->name} checked out".($attendance->duration_label ? " after {$attendance->duration_label}." : '.'));
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        $attendance->load('customer');
        $attendance->delete();

        Audit::record('attendance.deleted', null, "Visit of {$attendance->customer->name} on {$attendance->checked_in_at->format('d M Y H:i')} deleted".($attendance->was_override ? ' (it was an override admission)' : ''));

        return back()->with('success', 'Visit record deleted.');
    }

    /** A valid date from the query string, otherwise today. Future dates are allowed but show nothing. */
    private function dateFrom(mixed $value): Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value)->startOfDay() : now()->startOfDay();
        } catch (\Throwable) {
            return now()->startOfDay();
        }
    }
}
