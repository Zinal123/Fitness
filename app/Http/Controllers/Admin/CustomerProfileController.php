<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CyclePhase;
use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\FitnessProfileRequest;
use App\Models\FitnessProfile;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\ExerciseSuggester;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trainer tools on a customer's schedule: their profile (goal, body, limitations)
 * and exercise suggestions built from it. Routes are guarded by "can:fitness_profiles.*".
 *
 * The cycle fields are never edited here (the customer owns that data) and are only
 * shown to staff holding "cycle.view", and only if the customer turned tracking on.
 */
class CustomerProfileController extends Controller
{
    use EnsuresManagedCustomer;

    public function edit(Request $request, User $customer): View
    {
        $this->ensureCustomer($customer);

        $profile = $customer->fitnessProfile ?? new FitnessProfile();

        return view('admin.schedules.profile', [
            'customer' => $customer,
            'profile' => $profile,
            'cycle' => $this->cycleFor($request, $profile),
        ]);
    }

    public function update(FitnessProfileRequest $request, User $customer): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validated();
        $data['limitations'] = array_values($request->input('limitations', []));
        $data['updated_by'] = $request->user()->id;

        $customer->fitnessProfile()->updateOrCreate([], $data);

        return redirect()->route('admin.schedules.suggestions', $customer)->with('success', "Profile of {$customer->name} saved.");
    }

    public function suggestions(Request $request, User $customer, ExerciseSuggester $suggester): View
    {
        $this->ensureCustomer($customer);

        $profile = $customer->fitnessProfile;
        $cycle = $this->cycleFor($request, $profile);

        // Which phase to tailor to: today's by default, or one the trainer previews (?phase=luteal / none).
        $requested = $request->query('phase');
        $phase = null;

        if ($cycle) {
            $phase = match (true) {
                $requested === 'none' => null,
                CyclePhase::tryFrom((string) $requested) !== null => CyclePhase::tryFrom($requested),
                default => $cycle['today']['phase'] ?? null,
            };
        }

        return view('admin.schedules.suggestions', [
            'customer' => $customer,
            'profile' => $profile,
            'cycle' => $cycle,
            'phase' => $phase,
            'suggestions' => $suggester->suggest($customer, $phase)->groupBy(fn ($row) => $row['exercise']->muscle_group),
            'today' => ScheduledExercise::today(),
        ]);
    }

    /**
     * Cycle details for staff, or null when they may not see them, the customer did not opt in,
     * or there is nothing usable to show.
     *
     * @return array{status: string, today: array|null, outlook: array}|null
     */
    private function cycleFor(Request $request, ?FitnessProfile $profile): ?array
    {
        if (! $profile || ! $profile->tracks_cycle || ! $request->user()->can('cycle.view')) {
            return null;
        }

        // Health data: leave a trace of every staff member who looks at it (once per 10 minutes, so refreshes don't flood).
        $owner = $profile->user;
        Audit::recordOnce('cycle.viewed', $profile, "{$request->user()->name} viewed the cycle data of {$owner->name}");

        return [
            'status' => $profile->cycleStatus(),
            'today' => $profile->phaseOn(now()),
            'outlook' => $profile->outlook(28),
        ];
    }

}
