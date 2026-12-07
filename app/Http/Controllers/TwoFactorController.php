<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Two-step login" settings for the signed-in person: turn it on, see recovery codes, turn it off.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request, TwoFactorService $twoFactor): View
    {
        $user = $request->user();
        $settingUp = $user->two_factor_secret !== null && ! $user->hasTwoFactorEnabled();

        return view('two-factor.show', [
            'enabled' => $user->hasTwoFactorEnabled(),
            'required' => $user->mustUseTwoFactor(),
            'settingUp' => $settingUp,
            'secret' => $settingUp ? $user->two_factor_secret : null,
            'qr' => $settingUp ? $twoFactor->qrSvg($user, $user->two_factor_secret) : null,
            'remaining' => $user->hasTwoFactorEnabled() ? $twoFactor->remainingRecoveryCodes($user) : 0,
            // Shown exactly once, right after they are created.
            'recoveryCodes' => session('recovery_codes'),
        ]);
    }

    /** Step 1: create a secret and show the QR code. */
    public function enable(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        if ($request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.show');
        }

        $twoFactor->startSetup($request->user());

        return redirect()->route('two-factor.show');
    }

    /** Step 2: prove the app works by entering the code it shows. */
    public function confirm(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        $codes = $twoFactor->confirm($request->user(), $request->input('code'));

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not correct. Check the app and try the new code.']);
        }

        Audit::record('auth.2fa_enabled', $request->user(), "{$request->user()->email} turned on two-step login");

        return redirect()->route('two-factor.show')->with('recovery_codes', $codes)->with('success', 'Two-step login is on.');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validateWithBag('recovery', ['password' => ['required', 'current_password']]);
        abort_unless($request->user()->hasTwoFactorEnabled(), 404);

        $codes = $twoFactor->regenerateRecoveryCodes($request->user());
        Audit::record('auth.2fa_recovery_regenerated', $request->user(), "{$request->user()->email} made new recovery codes");

        return redirect()->route('two-factor.show')->with('recovery_codes', $codes)->with('success', 'New recovery codes created. The old ones no longer work.');
    }

    /** Turn it off. Needs the password and a current code, so a stolen session cannot remove it. */
    public function disable(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->mustUseTwoFactor()) {
            return back()->with('error', 'Your role requires two-step login, so it cannot be turned off.');
        }

        $request->validateWithBag('disable', [
            'password' => ['required', 'current_password'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        $ok = $twoFactor->verifyCode($user, (string) $request->input('code')) || $twoFactor->useRecoveryCode($user, (string) $request->input('code'));

        if (! $ok) {
            throw ValidationException::withMessages(['code' => 'That code is not correct.'])->errorBag('disable');
        }

        $twoFactor->disable($user);
        Audit::record('auth.2fa_disabled', $user, "{$user->email} turned off two-step login");

        return redirect()->route('two-factor.show')->with('success', 'Two-step login is off.');
    }
}
