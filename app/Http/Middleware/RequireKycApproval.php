<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member whose sign-up is not approved yet (waiting, or rejected) only gets the "approval status" page,
 * their profile and sign-out. Every other page sends them there. Staff are never affected.
 */
class RequireKycApproval
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $waiting = $user?->mustWaitForKyc() ?? false;
        // The menu reads this instead of asking again.
        $request->attributes->set('kyc_wait', $waiting);

        if ($waiting) {
            if ($request->expectsJson()) {
                abort(403, 'Your sign-up has not been approved yet.');
            }

            return redirect()->route('kyc.status');
        }

        return $next($request);
    }
}
