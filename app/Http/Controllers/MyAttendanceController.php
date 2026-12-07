<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Services\AttendanceStats;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: my own visits. A customer only ever sees their own rows.
 */
class MyAttendanceController extends Controller
{
    public function __invoke(Request $request, AttendanceStats $stats): View
    {
        $user = $request->user();

        return view('my-attendance', [
            'stats' => $stats->forCustomer($user),
            'visits' => Attendance::where('customer_id', $user->id)->latest('checked_in_at')->paginate(15),
        ]);
    }
}
