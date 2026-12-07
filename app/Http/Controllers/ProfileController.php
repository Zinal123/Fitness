<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\DataRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->except('avatar'));

        if ($request->hasFile('avatar')) {
            $old = $user->avatar;
            $user->avatar = $request->file('avatar')->store('avatars', 'public');

            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        // A new address must be proven before the account keeps working: send the link straight away.
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Close the user's account (it is hidden and can be restored by staff; nothing is erased).
     * Members do not use this: they ask for deletion on "Privacy and my data", which really erases their data.
     */
    public function destroy(Request $request, DataRequestService $privacy): RedirectResponse
    {
        if ($privacy->canBeErased($request->user())) {
            return Redirect::route('my-data')->with('error', 'To delete your account, send a request here.');
        }

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // The last super admin must not be able to remove themselves.
        abort_if($user->isSuperAdmin(), 403, 'Super admin accounts cannot be self-deleted.');

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
