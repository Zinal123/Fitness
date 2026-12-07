<?php

namespace App\Http\Middleware;

use App\Services\GlobalControls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance mode that staff switch on from the Global controls page (laravel's own "artisan down" still works too).
 * Everybody sees the maintenance page, except people who may manage the controls (they must be able to switch it off again),
 * the sign-in pages, the health check and the payment webhook.
 */
class MaintenanceSwitch
{
    /** Paths that stay open so that an admin can sign in (the sign-in POST has no route name, so these are paths) and the outside world keeps working. */
    private const OPEN_PATHS = ['login', 'logout', 'two-factor-challenge', 'forgot-password', 'reset-password', 'reset-password/*', 'up', 'webhooks/razorpay'];

    public function __construct(private GlobalControls $controls)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->controls->maintenance() || $request->is(...self::OPEN_PATHS)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user && $user->can('controls.edit')) {
            return $next($request);
        }

        $message = $this->controls->maintenanceMessage();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 503, ['Retry-After' => 300]);
        }

        return response()->view('maintenance', ['message' => $message], 503, ['Retry-After' => 300]);
    }
}
