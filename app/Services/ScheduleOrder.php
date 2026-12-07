<?php

namespace App\Services;

use App\Models\ScheduledExercise;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the order of a customer's exercises within a weekday: positions are always 1, 2, 3 ...
 * with no gaps or duplicates, so "first exercise / second exercise" is unambiguous.
 *
 * The trainer's exercises and the ones the member added are numbered apart ($byMember), so neither side can
 * reorder the other's; on screen the trainer's come first.
 */
class ScheduleOrder
{
    /** Position for a new exercise appended to the end of the day. */
    public function nextPosition(int $customerId, int $day, bool $byMember = false): int
    {
        return (int) ScheduledExercise::where('customer_id', $customerId)->where('day_of_week', $day)->where('by_member', $byMember)->max('sort_order') + 1;
    }

    /** Close gaps / break ties: re-number the day's exercises 1..n in their current order. */
    public function compact(int $customerId, int $day, bool $byMember = false): void
    {
        $this->renumber($this->orderedIds($customerId, $day, $byMember));
    }

    /** Swap an exercise with its neighbour ("up" = earlier in the day). Does nothing at the ends. */
    public function move(ScheduledExercise $item, string $direction): void
    {
        DB::transaction(function () use ($item, $direction) {
            $ids = $this->orderedIds($item->customer_id, $item->day_of_week, $item->by_member);
            $index = array_search($item->id, $ids, true);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index !== false && isset($ids[$target])) {
                [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
            }

            $this->renumber($ids);
        });
    }

    /**
     * Put an exercise on $day at $position (1 = first). A null or too-large position means "last".
     * Moving to another day also closes the gap it leaves behind.
     */
    public function place(ScheduledExercise $item, int $day, ?int $position = null): void
    {
        DB::transaction(function () use ($item, $day, $position) {
            $oldDay = $item->day_of_week;

            $others = array_values(array_diff($this->orderedIds($item->customer_id, $day, $item->by_member), [$item->id]));
            $index = $position === null ? count($others) : max(0, min($position - 1, count($others)));
            array_splice($others, $index, 0, [$item->id]);

            ScheduledExercise::whereKey($item->id)->update(['day_of_week' => $day]);
            $this->renumber($others);

            if ($oldDay !== $day) {
                $this->compact($item->customer_id, $oldDay, $item->by_member);
            }

            $item->refresh();
        });
    }

    /** @return array<int, int> exercise ids of the day in their current order */
    private function orderedIds(int $customerId, int $day, bool $byMember): array
    {
        return ScheduledExercise::where('customer_id', $customerId)
            ->where('day_of_week', $day)
            ->where('by_member', $byMember)
            ->orderBy('sort_order')
            ->orderBy('id') // stable tiebreak for legacy rows that share a position
            ->lockForUpdate()
            ->pluck('id')
            ->all();
    }

    /** @param  array<int, int>  $ids */
    private function renumber(array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            ScheduledExercise::whereKey($id)->where('sort_order', '!=', $i + 1)->update(['sort_order' => $i + 1]);
        }
    }
}
