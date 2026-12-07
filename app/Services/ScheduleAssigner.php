<?php

namespace App\Services;

use App\Models\ScheduledExercise;
use Illuminate\Support\Facades\DB;

/**
 * Puts an exercise on the trainer's part of a client's week. An exercise can be on a day only once, so where the
 * member had added the same one themselves, the trainer's takes its place (and the member's ticks stay with it).
 */
class ScheduleAssigner
{
    /** What a trainer's assignment does not say is empty, never what the member had typed. */
    private const EMPTY = ['reps' => null, 'duration_minutes' => null, 'rest_seconds' => null, 'notes' => null];

    public function __construct(private ScheduleOrder $order)
    {
    }

    /**
     * @param  array<string, mixed>  $values  sets, reps, duration_minutes, rest_seconds, notes
     * @return bool false when the trainer already had this exercise on that day (nothing changes)
     */
    public function assign(int $customerId, int $exerciseId, int $day, array $values, int $trainerId): bool
    {
        return DB::transaction(function () use ($customerId, $exerciseId, $day, $values, $trainerId) {
            $key = ['customer_id' => $customerId, 'exercise_id' => $exerciseId, 'day_of_week' => $day];
            $item = ScheduledExercise::where($key)->lockForUpdate()->first() ?? new ScheduledExercise($key);

            if ($item->exists && ! $item->by_member) {
                return false;
            }

            $tookOver = $item->exists;

            $item->fill(array_merge(self::EMPTY, $values, [
                'trainer_id' => $trainerId,
                'by_member' => false,
                // Added to the end of the day: it becomes the next exercise in the routine.
                'sort_order' => $this->order->nextPosition($customerId, $day),
            ]))->save();

            if ($tookOver) {
                $this->order->compact($customerId, $day, true);
            }

            return true;
        });
    }

    /**
     * Before a trainer's item is changed to this exercise and day: if the member added the same one there, theirs gives
     * way and its ticks move to the trainer's item.
     */
    public function makeRoom(ScheduledExercise $keep, int $exerciseId, int $day): void
    {
        $own = ScheduledExercise::addedByMember()
            ->where('customer_id', $keep->customer_id)
            ->where('exercise_id', $exerciseId)
            ->where('day_of_week', $day)
            ->whereKeyNot($keep->id)
            ->first();

        if (! $own) {
            return;
        }

        $ticked = $keep->completions()->get()->map(fn ($c) => $c->completed_on->toDateString())->all();

        foreach ($own->completions()->get() as $completion) {
            if (! in_array($completion->completed_on->toDateString(), $ticked, true)) {
                $completion->update(['scheduled_exercise_id' => $keep->id]);
            }
        }

        $own->delete();
        $this->order->compact($keep->customer_id, $day, true);
    }
}
