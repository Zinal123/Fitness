<?php

namespace App\Http\Controllers;

use App\Http\Requests\FitnessProfileRequest;
use App\Models\FitnessProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: my goals, body measurements, limitations and (optional) cycle tracking.
 */
class MyFitnessController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $profile = $user->fitnessProfile ?? new FitnessProfile([
            'cycle_length_days' => FitnessProfile::CYCLE_DEFAULT_LENGTH,
            'period_length_days' => FitnessProfile::CYCLE_DEFAULT_PERIOD,
        ]);

        return view('my-fitness', [
            'profile' => $profile,
            // The cycle section is for people who can menstruate; hidden for users who set their gender to male.
            'cycleAvailable' => $user->gender !== 'male',
            'today' => $profile->phaseOn(now()),
            'outlook' => $profile->outlook(28),
        ]);
    }

    public function update(FitnessProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->except(['tracks_cycle', 'cycle_length_days', 'period_length_days', 'last_period_start', 'cycle_irregular']);
        $data['limitations'] = array_values($request->input('limitations', []));
        $data['updated_by'] = $user->id;

        $tracks = $request->boolean('tracks_cycle') && $user->gender !== 'male';

        if ($tracks) {
            $data += [
                'tracks_cycle' => true,
                'cycle_length_days' => (int) $request->input('cycle_length_days', FitnessProfile::CYCLE_DEFAULT_LENGTH),
                'period_length_days' => (int) $request->input('period_length_days', FitnessProfile::CYCLE_DEFAULT_PERIOD),
                'cycle_irregular' => $request->boolean('cycle_irregular'),
                'last_period_start' => $request->input('last_period_start'),
            ];
        } else {
            // Switching tracking off also deletes the data, so nothing sensitive lingers.
            $data += [
                'tracks_cycle' => false,
                'cycle_length_days' => FitnessProfile::CYCLE_DEFAULT_LENGTH,
                'period_length_days' => FitnessProfile::CYCLE_DEFAULT_PERIOD,
                'cycle_irregular' => false,
                'last_period_start' => null,
            ];
        }

        $user->fitnessProfile()->updateOrCreate([], $data);

        return redirect()->route('my-fitness')->with('success', 'Your fitness profile was saved.');
    }

    /** One tap: "my period started today". Only for people who turned cycle tracking on. */
    public function periodStarted(Request $request): RedirectResponse
    {
        $profile = $request->user()->fitnessProfile;

        if (! $profile || ! $profile->tracks_cycle) {
            return redirect()->route('my-fitness')->with('error', 'Turn on cycle tracking first.');
        }

        $profile->update(['last_period_start' => now()->toDateString(), 'cycle_irregular' => false]);

        return redirect()->route('my-fitness')->with('success', 'Noted: your cycle now starts today.');
    }
}
