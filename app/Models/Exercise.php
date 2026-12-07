<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exercise extends Model
{
    use HasFactory;

    /**
     * The groups the gym starts with. The live list is the body chart (MuscleGroup), which staff can edit;
     * this one only seeds it and is the fallback when that table does not exist yet.
     *
     * @var array<string, string> value => label
     */
    public const MUSCLE_GROUPS = [
        'chest' => 'Chest',
        'back' => 'Back',
        'shoulders' => 'Shoulders',
        'arms' => 'Arms',
        'legs' => 'Legs',
        'glutes' => 'Glutes',
        'core' => 'Core',
        'cardio' => 'Cardio',
        'full_body' => 'Full body',
        'mobility' => 'Mobility & stretching',
    ];

    /** @var array<string, string> */
    public const INTENSITIES = [
        'low' => 'Low (gentle, easy to recover from)',
        'moderate' => 'Moderate',
        'high' => 'High (hard or high-impact)',
    ];

    /** @var array<string, string> */
    public const DIFFICULTIES = [
        'beginner' => 'Beginner',
        'intermediate' => 'Intermediate',
        'advanced' => 'Advanced',
    ];

    protected $fillable = [
        'name',
        'muscle_group',
        'equipment',
        'intensity',
        'difficulty',
        'goals',
        'avoid_for',
        'description',
        'video_url',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'goals' => 'array',
        'avoid_for' => 'array',
    ];

    public function scheduledExercises(): HasMany
    {
        return $this->hasMany(ScheduledExercise::class);
    }

    public function getMuscleGroupLabelAttribute(): string
    {
        return MuscleGroup::label($this->muscle_group);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** What a member can add to their own week: active, in a muscle group the gym shows (the same as their body chart). */
    public function scopeBuildable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereIn('muscle_group', array_keys(MuscleGroup::options()));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $query->when($term !== '', function (Builder $q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('equipment', 'like', $like));
        });
    }
}
