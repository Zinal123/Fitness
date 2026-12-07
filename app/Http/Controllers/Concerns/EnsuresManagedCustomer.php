<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\RoleName;
use App\Models\User;

/**
 * For trainer tools that work on one customer: the person must be a customer, and the staff member
 * must be allowed to work with them (assigned to them, or "schedules.all"). Anything else is a 404,
 * the same answer as a customer that does not exist, so trainers cannot probe for other people's clients.
 */
trait EnsuresManagedCustomer
{
    private function ensureCustomer(User $customer): void
    {
        abort_unless($customer->hasRole(RoleName::Customer->value), 404);
        abort_unless(auth()->user()->canManageClient($customer), 404);
    }
}
