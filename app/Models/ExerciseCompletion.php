<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Customer X did planned exercise Y on date Z."
 */
class ExerciseCompletion extends Model
{
    protected $fillable = [
        'customer_id',
        'scheduled_exercise_id',
        'completed_on',
    ];

    protected $casts = [
        'completed_on' => 'date',
    ];

    // Store a plain "Y-m-d" date so date comparisons behave the same on every database.
    public function setCompletedOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['completed_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function scheduledExercise(): BelongsTo
    {
        return $this->belongsTo(ScheduledExercise::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}
