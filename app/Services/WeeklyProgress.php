<?php

namespace App\Services;

use App\Models\ExerciseCompletion;
use App\Models\ScheduledExercise;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a customer has ticked off in one Monday-Sunday week.
 * Loads the week's ticks with a single query.
 */
class WeeklyProgress
{
    public readonly Carbon $start;

    public readonly Carbon $end;

    /** @var array<string, true> "scheduledExerciseId|Y-m-d" => true */
    private array $done = [];

    public function __construct(User $customer, ?Carbon $reference = null)
    {
        $this->start = ($reference ?? now())->copy()->startOfWeek()->startOfDay();
        $this->end = $this->start->copy()->addDays(6);

        ExerciseCompletion::query()
            ->where('customer_id', $customer->id)
            ->whereBetween('completed_on', [$this->start->toDateString(), $this->end->toDateString()])
            ->get(['scheduled_exercise_id', 'completed_on'])
            ->each(fn (ExerciseCompletion $c) => $this->done[$c->scheduled_exercise_id.'|'.$c->completed_on->toDateString()] = true);
    }

    /** Was this planned exercise ticked on its own day of this week? */
    public function isDone(ScheduledExercise $item): bool
    {
        $date = ScheduledExercise::dateInWeek($item->day_of_week, $this->start)->toDateString();

        return isset($this->done[$item->id.'|'.$date]);
    }

    /** @param  Collection<int, ScheduledExercise>  $items */
    public function doneIn(Collection $items): int
    {
        return $items->filter(fn (ScheduledExercise $item) => $this->isDone($item))->count();
    }

    /**
     * @param  Collection<int, Collection<int, ScheduledExercise>>  $byDay  items grouped by weekday
     * @return array{done: int, total: int, percent: int}
     */
    public function summary(Collection $byDay): array
    {
        $items = $byDay->flatten();
        $total = $items->count();
        $done = $this->doneIn($items);

        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) round($done / $total * 100) : 0];
    }
}
