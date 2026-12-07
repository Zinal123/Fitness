<?php

namespace App\Services;

use App\Enums\CyclePhase;
use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Suggests library exercises for a customer from their goal, level and limitations,
 * and (optionally) the intensity that tends to suit their current cycle phase.
 *
 * It is a helper for the trainer, not an authority: every suggestion lists its reasons
 * and the trainer decides what to assign.
 */
class ExerciseSuggester
{
    private const LEVEL_RANK = ['beginner' => 1, 'intermediate' => 2, 'advanced' => 3];

    /**
     * @return Collection<int, array{exercise: Exercise, score: int, reasons: array<int, string>}> best first
     */
    public function suggest(User $customer, ?CyclePhase $phase = null, int $perGroup = 4): Collection
    {
        $profile = $customer->fitnessProfile;

        $level = self::LEVEL_RANK[$profile?->experience ?? 'beginner'] ?? 1;
        $goals = $profile?->goalList() ?? [];
        $limitations = $profile?->limitations ?? [];
        // What the client added themselves can still be suggested: assigning it puts it on the trainer's plan.
        $alreadyAssigned = $customer->scheduledExercises()->fromTrainer()->pluck('exercise_id')->all();

        return Exercise::active()->get()
            ->reject(fn (Exercise $e) => in_array($e->id, $alreadyAssigned, true))
            ->reject(fn (Exercise $e) => (self::LEVEL_RANK[$e->difficulty] ?? 1) > $level)
            ->reject(fn (Exercise $e) => $this->conflicts($e, $limitations) !== [])
            ->map(fn (Exercise $e) => $this->score($e, $goals, $phase))
            ->sort($this->bestFirst(...))
            // Keep a spread of muscle groups instead of ten chest exercises.
            ->groupBy(fn ($row) => $row['exercise']->muscle_group)
            ->flatMap(fn (Collection $rows) => $rows->take($perGroup))
            ->sort($this->bestFirst(...))
            ->values();
    }

    /** Highest score first; alphabetical among equals so the list is stable. */
    private function bestFirst(array $a, array $b): int
    {
        return [$b['score'], $a['exercise']->name] <=> [$a['score'], $b['exercise']->name];
    }

    /**
     * Which of these limitations speak against the exercise: the ones it is tagged to avoid, and for hard (high intensity)
     * work also a heart/blood-pressure condition or pregnancy. The one rule behind both the trainer's suggestions
     * (which leave such exercises out) and the warnings on the member's body chart.
     *
     * @param  array<int, string>  $limitations
     * @return array<int, string> limitation keys; empty = nothing speaks against it
     */
    public function conflicts(Exercise $exercise, array $limitations): array
    {
        $avoid = $exercise->avoid_for ?? [];

        if ($exercise->intensity === 'high') {
            $avoid = array_merge($avoid, ['heart_bp', 'pregnancy']);
        }

        return array_values(array_intersect($limitations, $avoid));
    }

    /**
     * conflicts() in words, for warnings on screen.
     *
     * @param  array<int, string>  $limitations
     * @return array<int, string>
     */
    public function cautionLabels(Exercise $exercise, array $limitations): array
    {
        return array_map(fn ($key) => FitnessProfile::LIMITATIONS[$key] ?? $key, $this->conflicts($exercise, $limitations));
    }

    /** @return array{exercise: Exercise, score: int, reasons: array<int, string>} */
    private function score(Exercise $exercise, array $goals, ?CyclePhase $phase): array
    {
        $score = 0;
        $reasons = [];

        // Each of the member's goals this exercise supports counts, so one that fits two goals ranks above one that fits one.
        $matching = array_values(array_intersect($goals, $exercise->goals ?? []));

        if ($matching !== []) {
            $score += 3 + (count($matching) - 1);
            $reasons[] = 'Supports '.(count($matching) > 1 ? 'goals' : 'goal').': '.implode(', ', array_map(fn ($goal) => strtolower(FitnessProfile::GOALS[$goal]), $matching));
        }

        if ($phase) {
            $fit = $phase->fit($exercise->intensity);
            $score += $fit;

            if ($fit >= 3) {
                $reasons[] = ucfirst($exercise->intensity).' intensity suits the '.strtolower($phase->label());
            }
        } else {
            $score += 1;
        }

        $reasons[] = ucfirst($exercise->difficulty).' · '.$exercise->intensity.' intensity';

        return ['exercise' => $exercise, 'score' => $score, 'reasons' => $reasons];
    }
}
