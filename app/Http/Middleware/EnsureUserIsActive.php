<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out accounts that were deactivated or force-logged-out while they had a live session.
 */
class EnsureUserIsActive
{
    /** Session key holding the moment this browser signed in (set by the Login event listener). */
    public const SIGNED_IN_AT = 'signed_in_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            return $this->signOut($request, 'Your account is inactive. Please contact the gym.');
        }

        if ($user) {
            $signedInAt = $request->session()->get(self::SIGNED_IN_AT);
            $revokedAt = $user->sessions_revoked_at;

            if ($signedInAt === null && $revokedAt === null) {
                // A session from before this check existed: start counting from now.
                $request->session()->put(self::SIGNED_IN_AT, now()->timestamp);
            } elseif ($revokedAt !== null && ($signedInAt === null || $signedInAt < $revokedAt->timestamp)) {
                return $this->signOut($request, 'You were signed out by the gym. Please sign in again.');
            }
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
