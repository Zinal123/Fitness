<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One exercise on a customer's week, on a given weekday. The schedule repeats every week.
 *
 * Usually a trainer assigned it. With "by_member" the customer added it themselves: they alone change it, staff only see
 * it, and it is not part of the trainer's plan (not copied, not saved to templates, not counted as a plan to follow).
 * Anything that is about the trainer's plan must ask for fromTrainer().
 */
class ScheduledExercise extends Model
{
    /** @var array<int, string> ISO weekday => name */
    public const DAYS = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    protected $fillable = [
        'customer_id',
        'trainer_id',
        'by_member',
        'exercise_id',
        'day_of_week',
        'sort_order',
        'sets',
        'reps',
        'duration_minutes',
        'rest_seconds',
        'notes',
    ];

    /** How many exercises of their own a member can have on one day. */
    public const MEMBER_LIMIT_PER_DAY = 15;

    protected $attributes = ['by_member' => false];

    protected $casts = [
        'by_member' => 'boolean',
        'day_of_week' => 'integer',
        'sort_order' => 'integer',
        'sets' => 'integer',
        'reps' => 'integer',
        'duration_minutes' => 'integer',
        'rest_seconds' => 'integer',
    ];

    public function scopeFromTrainer(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('by_member'), false);
    }

    public function scopeAddedByMember(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('by_member'), true);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id')->withTrashed();
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function completions(): HasMany
    {
        return $this->hasMany(ExerciseCompletion::class);
    }

    /** The calendar date this weekday falls on in the week that contains $reference (Mon-Sun weeks). */
    public static function dateInWeek(int $isoDay, ?Carbon $reference = null): Carbon
    {
        return ($reference ?? now())->copy()->startOfWeek()->addDays($isoDay - 1)->startOfDay();
    }

    public function getDayNameAttribute(): string
    {
        return self::DAYS[$this->day_of_week];
    }

    /** "3 sets × 12 reps" or "3 sets × 10 min". */
    public function getPrescriptionAttribute(): string
    {
        $parts = [$this->sets.' '.($this->sets === 1 ? 'set' : 'sets')];

        if ($this->reps) {
            $parts[] = $this->reps.' reps';
        }

        if ($this->duration_minutes) {
            $parts[] = $this->duration_minutes.' min';
        }

        return implode(' × ', $parts);
    }

    /** Today's ISO weekday in the app timezone (APP_TIMEZONE). */
    public static function today(): int
    {
        return now()->dayOfWeekIso;
    }
}
