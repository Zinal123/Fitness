<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\BodyMeasurement;
use App\Models\Membership;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\TrainerDashboard;
use App\Services\WeeklyProgress;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $stats = null;
        $recentUsers = collect();
        $todaysWorkout = null;
        $todayDone = 0;
        $membership = null;
        $membershipStats = null;

        // Personal cards are for customers only; staff (who also pass every permission check) don't get them.
        $isCustomer = $user->hasRole(RoleName::Customer->value);

        if ($isCustomer && $user->can('my_schedule.view')) {
            $todaysWorkout = $user->scheduledExercises()
                ->where('day_of_week', ScheduledExercise::today())
                ->with('exercise')
                ->orderBy('by_member')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $todayDone = (new WeeklyProgress($user))->doneIn($todaysWorkout);
        }

        $showMembershipCard = $isCustomer && $user->can('my_membership.view');

        if ($showMembershipCard) {
            $membership = $user->currentMembership();
        }

        // Front desk numbers for staff; today's check-in status for customers.
        $attendanceStaff = $user->can('attendance.view')
            ? ['inside' => Attendance::inside()->count(), 'today' => Attendance::onDate(now())->count()]
            : null;
        $attendanceToday = $isCustomer && $user->can('my_attendance.view')
            ? Attendance::where('customer_id', $user->id)->onDate(now())->latest('checked_in_at')->first()
            : null;
        $showAttendanceCard = $isCustomer && $user->can('my_attendance.view');

        // Weight trend for customers: the last dozen weigh-ins and the change since the first one.
        $progressCard = null;

        if ($isCustomer && $user->can('my_progress.view')) {
            $weights = BodyMeasurement::where('customer_id', $user->id)->whereNotNull('weight_kg')->orderBy('measured_on')->get(['measured_on', 'weight_kg']);

            $progressCard = [
                'count' => $weights->count(),
                'latest' => $weights->last(),
                'change' => $weights->count() > 1 ? round($weights->last()->weight_kg - $weights->first()->weight_kg, 1) : null,
                'spark' => $weights->take(-12)->pluck('weight_kg')->all(),
            ];
        }

        if ($user->can('memberships.view')) {
            $membershipStats = [
                'active' => Membership::active()->count(),
                'expiring' => Membership::expiringWithin(7)->count(),
                // Money received on memberships sold this calendar month (cancelled sales excluded).
                'collected' => $user->can('memberships.edit')
                    ? Membership::notCancelled()->where('created_at', '>=', now()->startOfMonth())->sum('amount_paid')
                    : null,
            ];
        }

        if ($user->can('users.view')) {
            // Super admins stay invisible to everyone else, in the numbers too.
            $users = fn () => User::query()->when(! $user->isSuperAdmin(), fn ($q) => $q->withoutSuperAdmins());

            $stats = [
                'total' => $users()->count(),
                'active' => $users()->where('is_active', true)->count(),
                'inactive' => $users()->where('is_active', false)->count(),
                'new_this_month' => $users()->where('created_at', '>=', now()->startOfMonth())->count(),
                'customers' => $users()->role(RoleName::Customer->value)->count(),
                'roles' => $user->can('roles.view') ? Role::count() : null,
            ];

            $recentUsers = $users()->with('roles')->latest()->limit(5)->get();
        }

        // Trainers see their own clients and classes first, not the gym-wide numbers.
        $trainerPanel = $user->hasRole(RoleName::Trainer->value) && $user->can('schedules.view')
            ? app(TrainerDashboard::class)->for($user)
            : null;

        return view('dashboard', compact('trainerPanel', 'stats', 'recentUsers', 'todaysWorkout', 'todayDone', 'membership', 'showMembershipCard', 'membershipStats', 'attendanceStaff', 'attendanceToday', 'showAttendanceCard', 'progressCard'));
    }
}
