<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceStats;
use Illuminate\View\View;

/**
 * Trainers read how often a client comes to the gym: streak, visits per week and the visit list (read-only; the front desk records visits).
 * Route is guarded by "can:attendance.view"; trainers only reach their own clients.
 */
class ClientAttendanceController extends Controller
{
    use EnsuresManagedCustomer;

    public function show(User $customer, AttendanceStats $stats): View
    {
        $this->ensureCustomer($customer);

        return view('admin.schedules.attendance', [
            'customer' => $customer,
            'stats' => $stats->forCustomer($customer),
            'weeks' => $stats->weeklyVisits($customer),
            'visits' => Attendance::where('customer_id', $customer->id)->latest('checked_in_at')->paginate(15),
        ]);
    }
}
