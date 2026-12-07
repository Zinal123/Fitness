<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Services\TwoFactorService;
use App\Support\Audit;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Second step of sign-in: the person already typed the right password and now enters a code
 * from their authenticator app (or one of their recovery codes).
 */
class TwoFactorChallengeController extends Controller
{
    /** After this many wrong codes the account is locked out of the code step for a while. */
    private const MAX_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900;

    public function create(Request $request): View|RedirectResponse
    {
        return $this->pendingUser($request) ? view('auth.two-factor-challenge') : redirect()->route('login');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Please start again.']);
        }

        $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
        ]);

        $key = 'two-factor|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout($request));
            $request->session()->forget('two_factor');
            Audit::record('auth.2fa_locked', $user, "Too many wrong codes for {$user->email}", userId: $user->getKey());

            throw ValidationException::withMessages([
                'code' => 'Too many wrong codes. Wait '.ceil(RateLimiter::availableIn($key) / 60).' minutes, then sign in again.',
            ]);
        }

        $usedRecovery = false;

        if ($request->filled('recovery_code')) {
            $accepted = $usedRecovery = $twoFactor->useRecoveryCode($user, (string) $request->input('recovery_code'));
        } else {
            $accepted = $twoFactor->verifyCode($user, (string) $request->input('code'));
        }

        if (! $accepted) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            Audit::record('auth.2fa_failed', $user, "Wrong two-step code for {$user->email}", userId: $user->getKey());

            throw ValidationException::withMessages([
                $request->filled('recovery_code') ? 'recovery_code' : 'code' => 'That code is not valid.',
            ]);
        }

        RateLimiter::clear($key);

        $remember = (bool) ($request->session()->pull('two_factor')['remember'] ?? false);

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        if ($usedRecovery) {
            $left = $twoFactor->remainingRecoveryCodes($user);
            Audit::record('auth.2fa_recovery_used', $user, "{$user->email} signed in with a recovery code ({$left} left)", userId: $user->getKey());

            return redirect()->intended(RouteServiceProvider::HOME)
                ->with('warning', "You signed in with a recovery code. {$left} left: make new ones in Two-step login if you are running low.");
        }

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    /** The person who typed the right password a moment ago, if that is still valid. */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor');

        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('two_factor');

            return null;
        }

        $user = User::find($pending['id']);

        // The account may have been deactivated or had its two-step login removed in the meantime.
        if (! $user || ! $user->is_active || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget('two_factor');

            return null;
        }

        return $user;
    }
}
