<?php

namespace App\Http\Middleware;

use App\Enums\RoleName;
use App\Services\GlobalControls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the gym has switched "block all members" on, a member only gets the closed page (and sign-out).
 * Staff are never affected.
 */
class BlockMembersWhenClosed
{
    public function __construct(private GlobalControls $controls)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $this->controls->membersBlocked() && $user->hasRole(RoleName::Customer->value)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $this->controls->membersMessage()], 423);
            }

            return redirect()->route('members.closed');
        }

        return $next($request);
    }
}
