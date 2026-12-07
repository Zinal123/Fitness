<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A customer's purchase of a plan for a date range (both ends inclusive).
 * Status is derived from the dates, never stored: upcoming / active / frozen / expired / cancelled.
 */
class Membership extends Model
{
    use Auditable;

    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'upi' => 'UPI',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
    ];

    public const STATUSES = ['active', 'frozen', 'upcoming', 'expired', 'cancelled'];

    protected $fillable = [
        'customer_id',
        'plan_id',
        'created_by',
        'starts_on',
        'ends_on',
        'amount_paid',
        'payment_method',
        'is_trial',
        'auto_renew',
        'notes',
        'cancelled_at',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'amount_paid' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'is_trial' => 'boolean',
        'auto_renew' => 'boolean',
    ];

    // Store plain "Y-m-d" dates (not "Y-m-d 00:00:00") so date comparisons behave the same on every database.
    public function setStartsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['starts_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function setEndsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['ends_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'plan_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function freezes(): HasMany
    {
        return $this->hasMany(MembershipFreeze::class)->orderBy('starts_on');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isPaidOnline(): bool
    {
        return $this->payment_method === Payment::METHOD_ONLINE;
    }

    /** The freeze that covers today, if any. Uses the loaded relation when there is one (lists load it to avoid a query per row). */
    public function runningFreeze(): ?MembershipFreeze
    {
        // A membership that was never saved has no freezes (and nothing to ask the database about).
        if (! $this->exists && ! $this->relationLoaded('freezes')) {
            return null;
        }

        $freezes = $this->relationLoaded('freezes') ? $this->freezes : $this->freezes()->get();

        return $freezes->first(fn (MembershipFreeze $f) => $f->isRunning());
    }

    /** Days this membership has been (or is scheduled to be) frozen, over all its freezes. */
    public function frozenDaysTotal(): int
    {
        if (! $this->exists && ! $this->relationLoaded('freezes')) {
            return 0;
        }

        return (int) ($this->relationLoaded('freezes') ? $this->freezes->sum('days') : $this->freezes()->sum('days'));
    }

    /** The app-timezone calendar day. */
    public static function today(): Carbon
    {
        return now()->startOfDay();
    }

    public function getStatusAttribute(): string
    {
        $today = self::today();

        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->starts_on->gt($today) => 'upcoming',
            $this->ends_on->lt($today) => 'expired',
            $this->runningFreeze() !== null => 'frozen',
            default => 'active',
        };
    }

    /** Days left including today; 0 when not currently running. */
    public function getDaysLeftAttribute(): int
    {
        return $this->status === 'active' ? (int) self::today()->diffInDays($this->ends_on) + 1 : 0;
    }

    /** 0-100: how much of the membership period has elapsed. */
    public function getProgressPercentAttribute(): int
    {
        $today = self::today();

        if ($today->lt($this->starts_on)) {
            return 0;
        }

        $total = (int) $this->starts_on->diffInDays($this->ends_on) + 1;
        $elapsed = min($total, (int) $this->starts_on->diffInDays($today) + 1);

        return (int) round($elapsed / $total * 100);
    }

    // ---- scopes ---------------------------------------------------------

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    /** Memberships of customers who have not been deleted: removed members must not inflate the live numbers. */
    public function scopeForLiveCustomers(Builder $query): Builder
    {
        return $query->whereHas('customer', fn (Builder $q) => $q->whereNull('deleted_at'));
    }

    /** Running today and not paused: the memberships that let someone train. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->runningByDates()->whereDoesntHave('freezes', fn (Builder $q) => $q->running());
    }

    /** Paused today. */
    public function scopeFrozen(Builder $query): Builder
    {
        return $query->runningByDates()->whereHas('freezes', fn (Builder $q) => $q->running());
    }

    /** Not cancelled, customer not deleted, and today falls between the start and end dates (frozen or not). */
    public function scopeRunningByDates(Builder $query): Builder
    {
        $today = self::today()->toDateString();

        return $query->notCancelled()->forLiveCustomers()->where('starts_on', '<=', $today)->where('ends_on', '>=', $today);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->notCancelled()->forLiveCustomers()->where('starts_on', '>', self::today()->toDateString());
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->notCancelled()->where('ends_on', '<', self::today()->toDateString());
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->whereNotNull('cancelled_at');
    }

    /** Active memberships whose last day is within the next $days days (today counts). */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->active()->where('ends_on', '<=', self::today()->addDays($days)->toDateString());
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'active' => $query->active(),
            'frozen' => $query->frozen(),
            'upcoming' => $query->upcoming(),
            'expired' => $query->expired(),
            'cancelled' => $query->cancelled(),
            'expiring' => $query->expiringWithin(7),
            default => $query,
        };
    }

    /** Non-cancelled memberships of a customer whose dates overlap [$start, $end]. */
    public function scopeOverlapping(Builder $query, int $customerId, Carbon|string $start, Carbon|string $end, ?int $ignoreId = null): Builder
    {
        return $query->notCancelled()
            ->where('customer_id', $customerId)
            ->where('starts_on', '<=', Carbon::parse($end)->toDateString())
            ->where('ends_on', '>=', Carbon::parse($start)->toDateString())
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId));
    }
}
