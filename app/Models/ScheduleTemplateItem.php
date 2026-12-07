<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One exercise in a template: the same fields as a scheduled exercise, without a client.
 */
class ScheduleTemplateItem extends Model
{
    protected $fillable = ['schedule_template_id', 'exercise_id', 'day_of_week', 'sort_order', 'sets', 'reps', 'duration_minutes', 'rest_seconds', 'notes'];

    protected $casts = [
        'day_of_week' => 'integer',
        'sort_order' => 'integer',
        'sets' => 'integer',
        'reps' => 'integer',
        'duration_minutes' => 'integer',
        'rest_seconds' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ScheduleTemplate::class, 'schedule_template_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
