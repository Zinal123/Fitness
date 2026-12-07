<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member whose membership has run out only gets the renew screen (My membership, My payments and their profile).
 * Every other member page sends them there. Staff and members who are current (or never had a membership) are not affected.
 */
class RequireCurrentMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $locked = $user?->mustRenewMembership() ?? false;
        // The menu reads this instead of asking again.
        $request->attributes->set('must_renew', $locked);

        if ($locked) {
            if ($request->expectsJson()) {
                abort(403, 'Your membership has ended. Please renew it.');
            }

            return redirect()->route('my-membership')->with('error', 'Your membership has ended. Renew it to use the rest of your member area.');
        }

        return $next($request);
    }
}
