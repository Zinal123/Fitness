<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A pause on a membership (travel, injury, illness). The membership's end date was already moved back
 * by the same number of days when the freeze was created, so the member loses nothing.
 */
class MembershipFreeze extends Model
{
    use Auditable;

    protected $fillable = ['membership_id', 'starts_on', 'ends_on', 'days', 'reason', 'created_by'];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'days' => 'integer',
    ];

    // Plain "Y-m-d" dates, like on memberships, so comparisons behave the same on every database.
    public function setStartsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['starts_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function setEndsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['ends_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isRunning(): bool
    {
        $today = Membership::today();

        return $this->starts_on->lte($today) && $this->ends_on->gte($today);
    }

    public function isUpcoming(): bool
    {
        return $this->starts_on->gt(Membership::today());
    }

    /** A freeze that has not finished yet can still be shortened or cancelled. */
    public function isReleasable(): bool
    {
        return $this->ends_on->gte(Membership::today());
    }

    public function scopeRunning(Builder $query): Builder
    {
        $today = Membership::today()->toDateString();

        return $query->where('starts_on', '<=', $today)->where('ends_on', '>=', $today);
    }
}
