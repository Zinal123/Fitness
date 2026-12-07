<?php

namespace App\Http\Controllers;

use App\Http\Requests\KycDetailsRequest;
use App\Services\KycDetailsService;
use App\Services\KycService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What a member sees while their sign-up is waiting for approval (or was rejected). */
class KycStatusController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->mustWaitForKyc()) {
            return redirect()->route('dashboard');
        }

        return view('kyc-status', ['user' => $user->load('kycDetail'), 'detail' => $user->kycDetail]);
    }

    /** Saves the sign-up details (ID proof, photo, signature, emergency contact, ...). Open to a waiting or rejected member only. */
    public function saveDetails(KycDetailsRequest $request, KycDetailsService $details): RedirectResponse
    {
        abort_unless($request->user()->mustWaitForKyc(), 403);

        $details->save(
            $request->user(),
            $request->safe()->only(['id_type', 'emergency_contact_name', 'emergency_contact_phone', 'marital_status', 'biometric_consent']),
            $request->file('id_proof'),
            $request->file('photo'),
            $request->input('signature'),
        );

        return redirect()->route('kyc.status')->with('success', 'Your details were saved.');
    }

    public function resubmit(Request $request, KycService $kyc): RedirectResponse
    {
        $kyc->resubmit($request->user());

        return redirect()->route('kyc.status')->with('success', 'Sent for review again. We will email you when it is done.');
    }
}
