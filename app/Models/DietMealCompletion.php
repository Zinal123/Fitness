<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** "Member X ate planned meal Y on date Z." */
class DietMealCompletion extends Model
{
    protected $fillable = ['customer_id', 'diet_meal_id', 'completed_on'];

    protected $casts = ['completed_on' => 'date'];

    // Store a plain "Y-m-d" date so comparisons behave the same on every database.
    public function setCompletedOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['completed_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function meal(): BelongsTo
    {
        return $this->belongsTo(DietMeal::class, 'diet_meal_id');
    }
}
