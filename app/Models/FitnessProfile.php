<?php

namespace App\Models;

use App\Enums\CyclePhase;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a customer wants and what to watch out for. Drives exercise suggestions.
 * The cycle fields are optional, entered by the customer only, and cleared when they switch tracking off.
 */
class FitnessProfile extends Model
{
    use Auditable;

    /** Health data: the log says which fields changed, never their values. */
    protected bool $auditRedactAll = true;

    /** @var array<string, string> */
    public const GOALS = [
        'fat_loss' => 'Lose fat',
        'muscle_gain' => 'Build muscle',
        'strength' => 'Get stronger',
        'endurance' => 'Improve stamina',
        'flexibility' => 'Flexibility & mobility',
        'general' => 'General fitness',
    ];

    /** @var array<string, string> */
    public const EXPERIENCE = [
        'beginner' => 'Beginner (new or returning)',
        'intermediate' => 'Intermediate (training regularly)',
        'advanced' => 'Advanced (years of training)',
    ];

    /** Injuries / conditions an exercise can be tagged to avoid. @var array<string, string> */
    public const LIMITATIONS = [
        'knee' => 'Knee problem',
        'lower_back' => 'Lower-back problem',
        'shoulder' => 'Shoulder problem',
        'wrist' => 'Wrist problem',
        'neck' => 'Neck problem',
        'hip' => 'Hip problem',
        'ankle' => 'Ankle problem',
        'heart_bp' => 'Heart or blood-pressure condition',
        'pregnancy' => 'Pregnant or recently gave birth',
    ];

    public const CYCLE_DEFAULT_LENGTH = 28;

    public const CYCLE_DEFAULT_PERIOD = 5;

    protected $fillable = [
        'user_id',
        'goal',
        'goals',
        'experience',
        'height_cm',
        'weight_kg',
        'target_weight_kg',
        'days_per_week',
        'limitations',
        'notes',
        'tracks_cycle',
        'cycle_length_days',
        'period_length_days',
        'last_period_start',
        'cycle_irregular',
        'updated_by',
    ];

    protected $casts = [
        'goals' => 'array',
        'height_cm' => 'integer',
        'weight_kg' => 'decimal:1',
        'target_weight_kg' => 'decimal:1',
        'days_per_week' => 'integer',
        'limitations' => 'array',
        'tracks_cycle' => 'boolean',
        // Encrypted with the app key; holds last_period_start / cycle_length_days / period_length_days / cycle_irregular.
        'cycle_data' => 'encrypted:array',
    ];

    /** Never serialised, even though it is encrypted. */
    protected $hidden = ['cycle_data'];

    // ---- cycle details live in one encrypted block --------------------------------------
    //
    // last_period_start, cycle_length_days, period_length_days and cycle_irregular behave like normal
    // attributes (read, fill(), update()), but are stored inside "cycle_data". Values equal to the
    // defaults are not stored, so with tracking off nothing is left in the database at all.

    private function cycleValue(string $key, mixed $default = null): mixed
    {
        return ($this->cycle_data ?? [])[$key] ?? $default;
    }

    private function putCycleValue(string $key, mixed $value, mixed $default = null): void
    {
        $data = $this->cycle_data ?? [];

        if ($value === null || $value === $default) {
            unset($data[$key]);
        } else {
            $data[$key] = $value;
        }

        $this->cycle_data = $data ?: null;
    }

    public function getLastPeriodStartAttribute(): ?Carbon
    {
        $date = $this->cycleValue('last_period_start');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    public function setLastPeriodStartAttribute(Carbon|string|null $value): void
    {
        // A plain "Y-m-d" date, so comparisons behave the same on every database.
        $this->putCycleValue('last_period_start', $value === null ? null : Carbon::parse($value)->toDateString());
    }

    public function getCycleLengthDaysAttribute(): int
    {
        return (int) $this->cycleValue('cycle_length_days', self::CYCLE_DEFAULT_LENGTH);
    }

    public function setCycleLengthDaysAttribute(int|string|null $value): void
    {
        $this->putCycleValue('cycle_length_days', $value === null ? null : (int) $value, self::CYCLE_DEFAULT_LENGTH);
    }

    public function getPeriodLengthDaysAttribute(): int
    {
        return (int) $this->cycleValue('period_length_days', self::CYCLE_DEFAULT_PERIOD);
    }

    public function setPeriodLengthDaysAttribute(int|string|null $value): void
    {
        $this->putCycleValue('period_length_days', $value === null ? null : (int) $value, self::CYCLE_DEFAULT_PERIOD);
    }

    public function getCycleIrregularAttribute(): bool
    {
        return (bool) $this->cycleValue('cycle_irregular', false);
    }

    public function setCycleIrregularAttribute(bool|int|string|null $value): void
    {
        $this->putCycleValue('cycle_irregular', filter_var($value, FILTER_VALIDATE_BOOLEAN) ? true : null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<int, string> every goal the member picked (the older single "goal" counts when nothing else is saved) */
    public function goalList(): array
    {
        $goals = $this->goals ?: ($this->goal ? [$this->goal] : []);

        return array_values(array_filter($goals, fn ($goal) => isset(self::GOALS[$goal])));
    }

    /** The picked goals in words, e.g. "Lose fat, Build muscle". */
    public function getGoalLabelAttribute(): ?string
    {
        $labels = array_map(fn ($goal) => self::GOALS[$goal], $this->goalList());

        return $labels === [] ? null : implode(', ', $labels);
    }

    public function getExperienceLabelAttribute(): ?string
    {
        return self::EXPERIENCE[$this->experience] ?? null;
    }

    /** @return array<int, string> labels of the limitations the customer listed */
    public function getLimitationLabelsAttribute(): array
    {
        return collect($this->limitations ?? [])->map(fn ($key) => self::LIMITATIONS[$key] ?? $key)->values()->all();
    }

    /** Body Mass Index as a plain number (no category: BMI says little about an individual). */
    public function getBmiAttribute(): ?float
    {
        if (! $this->height_cm || ! $this->weight_kg) {
            return null;
        }

        return round((float) $this->weight_kg / (($this->height_cm / 100) ** 2), 1);
    }

    public function isComplete(): bool
    {
        return $this->goal !== null && $this->experience !== null;
    }

    // ---- menstrual cycle (optional) -------------------------------------

    /**
     * Why we can or cannot show a phase: off | incomplete | irregular | stale | ok.
     */
    public function cycleStatus(): string
    {
        return match (true) {
            ! $this->tracks_cycle => 'off',
            $this->last_period_start === null => 'incomplete',
            $this->cycle_irregular => 'irregular',
            // Projecting more than a few cycles ahead from an old date is guesswork.
            (int) $this->last_period_start->diffInDays(now()->startOfDay(), false) > $this->cycle_length_days * 3 => 'stale',
            default => 'ok',
        };
    }

    /** Day of the cycle (1 = first day of the period) on $date, or null if it can't be estimated. */
    public function cycleDayOn(Carbon $date): ?int
    {
        if ($this->cycleStatus() !== 'ok') {
            return null;
        }

        // Whole days, signed: negative when $date is before the recorded period (Carbon 3 returns floats).
        $sinceStart = (int) $this->last_period_start->diffInDays($date->copy()->startOfDay(), false);

        return $sinceStart < 0 ? null : ($sinceStart % $this->cycle_length_days) + 1;
    }

    public function phaseForDay(int $day): CyclePhase
    {
        $length = $this->cycle_length_days;
        $period = $this->period_length_days;

        // Ovulation is estimated ~14 days before the next period; the window is that day +/- 1.
        $ovulationStart = max($length - 14 - 1, $period + 1);

        return match (true) {
            $day <= $period => CyclePhase::Menstrual,
            $day < $ovulationStart => CyclePhase::Follicular,
            $day <= $ovulationStart + 2 => CyclePhase::Ovulatory,
            default => CyclePhase::Luteal,
        };
    }

    /** @return array{day: int, phase: CyclePhase}|null */
    public function phaseOn(Carbon $date): ?array
    {
        $day = $this->cycleDayOn($date);

        return $day === null ? null : ['day' => $day, 'phase' => $this->phaseForDay($day)];
    }

    /**
     * The next $days days with their estimated phase.
     *
     * @return array<int, array{date: Carbon, day: int, phase: CyclePhase}>
     */
    public function outlook(int $days = 28): array
    {
        $out = [];

        for ($i = 0; $i < $days; $i++) {
            $date = now()->startOfDay()->addDays($i);

            if ($info = $this->phaseOn($date)) {
                $out[] = ['date' => $date] + $info;
            }
        }

        return $out;
    }
}
