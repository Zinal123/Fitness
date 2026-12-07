<?php

namespace App\Listeners;

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Events\Login;

/**
 * Notes when this browser signed in, so "force logout" can tell older sign-ins from newer ones.
 */
class RememberSignInTime
{
    public function handle(Login $event): void
    {
        if ($event->guard === 'web' && app()->bound('session.store') && request()->hasSession()) {
            request()->session()->put(EnsureUserIsActive::SIGNED_IN_AT, now()->timestamp);
        }
    }
}
