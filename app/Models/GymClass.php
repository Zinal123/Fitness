<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of group class the gym offers (e.g. "Morning Yoga"): who teaches it and how many can join.
 * The dated occurrences are ClassSession rows.
 */
class GymClass extends Model
{
    use Auditable, HasFactory;

    protected $fillable = ['name', 'description', 'trainer_id', 'capacity', 'duration_minutes', 'is_active'];

    protected $casts = [
        'capacity' => 'integer',
        'duration_minutes' => 'integer',
        'is_active' => 'boolean',
    ];

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id')->withTrashed();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    public function auditLabel(): string
    {
        return "Class #{$this->getKey()} ({$this->name})";
    }
}
