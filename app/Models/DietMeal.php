<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One meal in a diet plan on one weekday. */
class DietMeal extends Model
{
    /** @var array<string, string> meal type => label, in the order of the day */
    public const TYPES = [
        'breakfast' => 'Breakfast',
        'morning_snack' => 'Morning snack',
        'lunch' => 'Lunch',
        'evening_snack' => 'Evening snack',
        'dinner' => 'Dinner',
    ];

    protected $fillable = ['diet_plan_id', 'day_of_week', 'meal_type', 'description', 'calories', 'protein_g', 'carbs_g', 'fat_g'];

    protected $casts = [
        'day_of_week' => 'integer',
        'calories' => 'integer',
        'protein_g' => 'integer',
        'carbs_g' => 'integer',
        'fat_g' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DietPlan::class, 'diet_plan_id');
    }

    public function completions(): HasMany
    {
        return $this->hasMany(DietMealCompletion::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->meal_type] ?? ucfirst(str_replace('_', ' ', $this->meal_type));
    }

    /** "420 kcal · P 30 g · C 40 g · F 12 g", leaving out what was not filled in. */
    public function getNutritionAttribute(): string
    {
        return collect([
            $this->calories !== null ? "{$this->calories} kcal" : null,
            $this->protein_g !== null ? "P {$this->protein_g} g" : null,
            $this->carbs_g !== null ? "C {$this->carbs_g} g" : null,
            $this->fat_g !== null ? "F {$this->fat_g} g" : null,
        ])->filter()->implode(' · ');
    }
}
