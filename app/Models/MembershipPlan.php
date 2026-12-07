<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipPlan extends Model
{
    use Auditable, HasFactory;

    protected $fillable = [
        'name',
        'description',
        'price',
        'duration_days',
        'trial_days',
        'grace_days',
        'features',
        'is_featured',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'duration_days' => 'integer',
        'trial_days' => 'integer',
        'grace_days' => 'integer',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'plan_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getFormattedPriceAttribute(): string
    {
        return Money::format($this->price);
    }

    /** "1 month", "3 months", "1 year", otherwise "45 days". */
    public function getDurationLabelAttribute(): string
    {
        $days = $this->duration_days;

        return match (true) {
            $days === 365 => '1 year',
            $days % 30 === 0 && $days < 365 => ($days / 30).' '.str('month')->plural($days / 30),
            default => $days.' '.str('day')->plural($days),
        };
    }

    /** @return array<int, string> benefits, one per line, blanks removed */
    public function getFeatureListAttribute(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->features))));
    }
}
