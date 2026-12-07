<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A part of the body on the gym's body chart (upper body, lower body ...). Muscle groups are mapped to one. */
class BodyPart extends Model
{
    use Auditable;

    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => MuscleGroup::forgetCatalog());
        static::deleted(fn () => MuscleGroup::forgetCatalog());
    }

    public function muscleGroups(): HasMany
    {
        return $this->hasMany(MuscleGroup::class)->orderBy('sort_order')->orderBy('label');
    }

    public function auditLabel(): string
    {
        return "Body part #{$this->getKey()} ({$this->name})";
    }
}
