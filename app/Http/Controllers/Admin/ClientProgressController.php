<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProgressReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trainers read a client's weight and body measurements (the customer logs them; staff cannot change them).
 * Route is guarded by "can:client_progress.view"; trainers only reach their own clients.
 */
class ClientProgressController extends Controller
{
    use EnsuresManagedCustomer;

    public function show(Request $request, User $customer): View
    {
        $this->ensureCustomer($customer);

        return view('admin.schedules.progress', ProgressReport::for($customer, $request->query('metric')) + ['customer' => $customer]);
    }
}
