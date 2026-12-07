<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * If the gym requires two-step login for this person's role (GYM_ENFORCE_2FA) and they have not set it up yet,
 * everything except the setup page, their profile and signing out is closed until they do.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->mustUseTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            return redirect()
                ->route('two-factor.show')
                ->with('warning', 'Your role needs two-step login. Set it up with an authenticator app to continue.');
        }

        return $next($request);
    }
}
