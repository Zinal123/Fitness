<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\MuscleGroup;
use App\Models\ScheduledExercise;
use App\Services\ExerciseSuggester;
use App\Services\WeeklyProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: the logged-in customer's own weekly schedule.
 * A customer can only ever see and tick their own rows.
 */

class MyScheduleController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = ScheduledExercise::today();
        $selected = (int) $request->query('day', $today);
        $selected = array_key_exists($selected, ScheduledExercise::DAYS) ? $selected : $today;

        $byDay = $user->scheduledExercises()
            ->with(['exercise', 'trainer'])
            // The trainer's exercises first, then the ones I added.
            ->orderBy('by_member')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('day_of_week');

        $progress = new WeeklyProgress($user);

        // Cycle phase on the day being viewed (this week's date for that weekday), if the customer opted in.
        $profile = $user->fitnessProfile;
        $cycle = $profile?->tracks_cycle ? $profile->phaseOn(ScheduledExercise::dateInWeek($selected)) : null;

        // Building my own week: what can be added, and which of it my injuries or conditions speak against.
        $canBuild = $user->can('my_schedule.edit');
        $library = collect();
        $cautions = [];

        if ($canBuild) {
            $exercises = Exercise::buildable()->orderBy('name')->get();
            $library = collect(MuscleGroup::options())
                ->mapWithKeys(fn ($label, $key) => [$label => $exercises->where('muscle_group', $key)->values()])
                ->filter->isNotEmpty();
            $suggester = app(ExerciseSuggester::class);

            foreach ($exercises->concat($byDay->flatten(1)->pluck('exercise'))->unique('id') as $exercise) {
                if ($labels = $suggester->cautionLabels($exercise, $profile?->limitations ?? [])) {
                    $cautions[$exercise->id] = $labels;
                }
            }
        }

        return view('my-schedule', [
            'canBuild' => $canBuild,
            'library' => $library,
            'cautions' => $cautions,
            'cycle' => $cycle,
            'needsProfile' => $user->can('my_fitness.view') && ! $profile?->isComplete(),
            'byDay' => $byDay,
            'today' => $today,
            'selected' => $selected,
            'progress' => $progress,
            'week' => $progress->summary($byDay),
            'canComplete' => $user->can('my_schedule.complete'),
        ]);
    }

    /** Tick an exercise off. Only today's exercises, only your own. Idempotent. */
    public function complete(Request $request, ScheduledExercise $item): RedirectResponse
    {
        if ($blocked = $this->guard($request, $item)) {
            return $blocked;
        }

        ExerciseCompletion::firstOrCreate([
            'scheduled_exercise_id' => $item->id,
            'completed_on' => now()->toDateString(),
        ], [
            'customer_id' => $request->user()->id,
        ]);

        return redirect()->route('my-schedule', ['day' => $item->day_of_week]);
    }

    /** Un-tick (e.g. a mis-tap). Only possible on the same day. */
    public function undo(Request $request, ScheduledExercise $item): RedirectResponse
    {
        if ($blocked = $this->guard($request, $item)) {
            return $blocked;
        }

        ExerciseCompletion::where('scheduled_exercise_id', $item->id)
            ->whereDate('completed_on', now()->toDateString())
            ->delete();

        return redirect()->route('my-schedule', ['day' => $item->day_of_week]);
    }

    private function guard(Request $request, ScheduledExercise $item): ?RedirectResponse
    {
        // Someone else's exercise: pretend it does not exist.
        abort_unless($item->customer_id === $request->user()->id, 404);

        if ($item->day_of_week !== ScheduledExercise::today()) {
            return redirect()
                ->route('my-schedule', ['day' => $item->day_of_week])
                ->with('error', "You can only tick off today's exercises.");
        }

        return null;
    }
}
