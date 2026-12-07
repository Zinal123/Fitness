<?php

namespace App\Services;

use App\Exceptions\ScheduleCopyException;
use App\Models\Exercise;
use App\Models\ScheduledExercise;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reuses a weekly schedule: copy one client's schedule to another, save a client's schedule as a template,
 * or apply a template to a client. All three go through apply(), so they behave the same way:
 *
 *  - only the trainer's plan is copied or saved: what a client added to their own week stays theirs alone;
 *  - "add" keeps what the client already has and skips an exercise the trainer already has on that day;
 *  - "replace" first removes the trainer's whole plan for the client (and the ticks on it), after the copy is known to have
 *    something to give; the client's own additions stay, unless the copy brings the same exercise on the same day;
 *  - exercises that were switched off in the library are left out, and the trainer is told how many.
 */
class ScheduleCopier
{
    /** The fields that describe one exercise on one day. */
    private const FIELDS = ['exercise_id', 'day_of_week', 'sort_order', 'sets', 'reps', 'duration_minutes', 'rest_seconds', 'notes'];

    public function __construct(private ScheduleAssigner $assigner)
    {
    }

    /** @return Collection<int, array<string, mixed>> */
    public function rowsFromClient(User $source): Collection
    {
        return $source->scheduledExercises()->fromTrainer()->get()->map(fn (ScheduledExercise $i) => $i->only(self::FIELDS))->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function rowsFromTemplate(ScheduleTemplate $template): Collection
    {
        return $template->items()->get()->map(fn (ScheduleTemplateItem $i) => $i->only(self::FIELDS))->values();
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     * @return array{added: int, skipped: int, inactive: int}
     *
     * @throws ScheduleCopyException
     */
    public function apply(User $target, iterable $rows, User $trainer, bool $replace, string $source): array
    {
        $rows = collect($rows)->sortBy([['day_of_week', 'asc'], ['sort_order', 'asc']])->values();

        if ($rows->isEmpty()) {
            throw new ScheduleCopyException("{$source} has nothing scheduled, so there is nothing to copy.");
        }

        $active = Exercise::whereIn('id', $rows->pluck('exercise_id'))->where('is_active', true)->pluck('id')->flip();
        $usable = $rows->filter(fn (array $row) => $active->has($row['exercise_id']))->values();
        $inactive = $rows->count() - $usable->count();

        // Never wipe a client's schedule to replace it with nothing.
        if ($usable->isEmpty()) {
            throw new ScheduleCopyException('Every exercise in '.$source.' is switched off in the exercise library, so nothing was copied.');
        }

        $result = DB::transaction(function () use ($target, $usable, $trainer, $replace) {
            if ($replace) {
                ScheduledExercise::fromTrainer()->where('customer_id', $target->id)->delete();
            }

            $added = 0;

            foreach ($usable as $row) {
                $values = collect($row)->only(['sets', 'reps', 'duration_minutes', 'rest_seconds', 'notes'])->all();

                $added += $this->assigner->assign($target->id, $row['exercise_id'], $row['day_of_week'], $values, $trainer->id) ? 1 : 0;
            }

            return ['added' => $added, 'skipped' => $usable->count() - $added];
        });

        Audit::record(
            $replace ? 'schedule.replaced' : 'schedule.copied',
            $target,
            "Schedule of {$target->name}: {$result['added']} exercises from {$source}".($replace ? ' (replacing the old schedule)' : ''),
        );

        return $result + ['inactive' => $inactive];
    }

    /**
     * Saves a client's weekly schedule as a template.
     *
     * @throws ScheduleCopyException
     */
    public function saveTemplate(string $name, ?string $description, User $source, User $by): ScheduleTemplate
    {
        $rows = $this->rowsFromClient($source);

        if ($rows->isEmpty()) {
            throw new ScheduleCopyException("{$source->name} has nothing scheduled, so there is nothing to save.");
        }

        return DB::transaction(function () use ($name, $description, $rows, $by) {
            $template = ScheduleTemplate::create(['name' => $name, 'description' => $description, 'created_by' => $by->id]);

            foreach ($rows as $row) {
                $template->items()->create($row);
            }

            return $template;
        });
    }
}
