<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\ScheduledExercise;
use App\Models\User;
use App\Services\ExerciseSuggester;
use App\Services\ScheduleOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer portal: the member builds their own part of the week from the exercise library, next to what the trainer
 * assigned. A member can only ever add, change, reorder or remove their own additions: the trainer's exercises (and
 * anyone else's) answer 404. Routes are guarded by "can:my_schedule.view" and "can:my_schedule.edit".
 */
class MyWorkoutController extends Controller
{
    public function __construct(private ScheduleOrder $order, private ExerciseSuggester $suggester)
    {
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->amountRules() + [
            'exercise_id' => ['required', 'integer'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'accept_caution' => ['nullable', 'boolean'],
        ], $this->messages() + ['days.required' => 'Pick at least one day.', 'exercise_id.required' => 'Choose an exercise.']);

        $me = $request->user();
        // Only what the picker offers: active exercises in a muscle group the gym shows.
        $exercise = Exercise::buildable()->find($data['exercise_id']);

        if (! $exercise) {
            throw ValidationException::withMessages(['exercise_id' => 'Choose an exercise from the list.']);
        }

        $cautions = $this->suggester->cautionLabels($exercise, $me->fitnessProfile?->limitations ?? []);

        if ($cautions !== [] && ! $request->boolean('accept_caution')) {
            throw ValidationException::withMessages(['accept_caution' => "{$exercise->name} is not advised with: ".implode(', ', $cautions).'. Ask a trainer first; if they are happy with it, tick "Add it anyway".']);
        }

        $amounts = collect($data)->only(['sets', 'reps', 'duration_minutes', 'rest_seconds', 'notes'])->all();
        $days = array_map('intval', $data['days']);
        sort($days);

        $result = DB::transaction(function () use ($me, $exercise, $amounts, $days) {
            // One add at a time per member, so a double click cannot slip past the checks below.
            User::whereKey($me->id)->lockForUpdate()->first();

            $result = ['added' => 0, 'there' => 0, 'full' => 0];

            foreach ($days as $day) {
                if (ScheduledExercise::where('customer_id', $me->id)->where('exercise_id', $exercise->id)->where('day_of_week', $day)->exists()) {
                    $result['there']++;

                    continue;
                }

                if (ScheduledExercise::addedByMember()->where('customer_id', $me->id)->where('day_of_week', $day)->count() >= ScheduledExercise::MEMBER_LIMIT_PER_DAY) {
                    $result['full']++;

                    continue;
                }

                ScheduledExercise::create($amounts + [
                    'customer_id' => $me->id,
                    'exercise_id' => $exercise->id,
                    'day_of_week' => $day,
                    'by_member' => true,
                    'sort_order' => $this->order->nextPosition($me->id, $day, true),
                ]);
                $result['added']++;
            }

            return $result;
        });

        $notes = array_filter([
            $result['there'] ? "{$result['there']} already had it" : null,
            $result['full'] ? "{$result['full']} full (at most ".ScheduledExercise::MEMBER_LIMIT_PER_DAY.' of your own a day)' : null,
        ]);

        $message = "{$exercise->name} added to {$result['added']} ".str('day')->plural($result['added']).($notes ? ' ('.implode(', ', $notes).')' : '').'.';

        return redirect()->route('my-schedule', ['day' => $days[0]])->with($result['added'] ? 'success' : 'error', $message);
    }

    /** Change how much of it: sets, reps or minutes, rest and my note. To change the day or the exercise, remove it and add it again. */
    public function update(Request $request, ScheduledExercise $item): RedirectResponse
    {
        $this->ensureMine($request, $item);

        $data = $request->validate($this->amountRules(), $this->messages());

        $item->update(array_merge(['reps' => null, 'duration_minutes' => null, 'rest_seconds' => null, 'notes' => null], $data));

        return $this->backTo($item->day_of_week)->with('success', 'Saved.');
    }

    /** Earlier or later among my own exercises of the day (the trainer's stay first, in the trainer's order). */
    public function move(Request $request, ScheduledExercise $item): RedirectResponse
    {
        $this->ensureMine($request, $item);

        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        $this->order->move($item, $direction);

        return $this->backTo($item->day_of_week);
    }

    /** Removing an exercise removes its tick history too, as when a trainer removes one. */
    public function destroy(Request $request, ScheduledExercise $item): RedirectResponse
    {
        $this->ensureMine($request, $item);

        $item->delete();
        $this->order->compact($item->customer_id, $item->day_of_week, true);

        return $this->backTo($item->day_of_week)->with('success', 'Removed from your week.');
    }

    private function ensureMine(Request $request, ScheduledExercise $item): void
    {
        abort_unless($item->customer_id === $request->user()->id && $item->by_member, 404);
    }

    private function backTo(int $day): RedirectResponse
    {
        return redirect()->route('my-schedule', ['day' => $day]);
    }

    /** @return array<string, array<int, string>> the same limits the trainer's form has */
    private function amountRules(): array
    {
        return [
            'sets' => ['required', 'integer', 'between:1,20'],
            'reps' => ['nullable', 'integer', 'between:1,200', 'required_without:duration_minutes'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,300', 'required_without:reps'],
            'rest_seconds' => ['nullable', 'integer', 'between:0,600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'reps.required_without' => 'Enter reps or a duration.',
            'duration_minutes.required_without' => 'Enter reps or a duration.',
        ];
    }
}
