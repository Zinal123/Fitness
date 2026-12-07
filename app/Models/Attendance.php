<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One gym visit: checked in at the desk, optionally checked out.
 */
class Attendance extends Model
{
    protected $fillable = [
        'customer_id',
        'membership_id',
        'checked_in_by',
        'checked_in_at',
        'checked_out_at',
        'checkout_reason',
        'limit_alerted_at',
        'was_override',
        'override_reason',
    ];

    protected $casts = [
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
        'limit_alerted_at' => 'datetime',
        'was_override' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by')->withTrashed();
    }

    /** Oldest check-in time that still counts as "inside". */
    public static function insideSince(): Carbon
    {
        return now()->subHours(config('gym.attendance.max_visit_hours'));
    }

    /** Checked in, not checked out, and recent enough to plausibly still be here. */
    public function scopeInside(Builder $query): Builder
    {
        return $query->whereNull('checked_out_at')->where('checked_in_at', '>=', self::insideSince());
    }

    /** Visits that started on the given calendar day (app timezone). */
    public function scopeOnDate(Builder $query, Carbon|string $date): Builder
    {
        $day = Carbon::parse($date)->startOfDay();

        return $query->whereBetween('checked_in_at', [$day, $day->copy()->endOfDay()]);
    }

    public function getIsInsideAttribute(): bool
    {
        return $this->checked_out_at === null && $this->checked_in_at->gte(self::insideSince());
    }

    /** Left open for so long that someone clearly forgot to check out. */
    public function getForgotCheckoutAttribute(): bool
    {
        return $this->checked_out_at === null && $this->checked_in_at->lt(self::insideSince());
    }

    /** Still inside after the session limit (when the gym does not close visits by itself). */
    public function getOverLimitAttribute(): bool
    {
        $limit = app(\App\Services\SessionLimits::class)->limitMinutes();

        return $limit > 0 && $this->is_inside && $this->checked_in_at->diffInMinutes(now()) >= $limit;
    }

    /** "closed at the session limit" / "left the gym area" for a visit the system ended, else null. */
    public function getCheckoutReasonLabelAttribute(): ?string
    {
        return \App\Services\SessionLimits::REASONS[$this->checkout_reason] ?? null;
    }

    public function getDurationMinutesAttribute(): ?int
    {
        return $this->checked_out_at ? (int) $this->checked_in_at->diffInMinutes($this->checked_out_at) : null;
    }

    /** "1h 25m", "45m" or null while still inside / never checked out. */
    public function getDurationLabelAttribute(): ?string
    {
        $minutes = $this->duration_minutes;

        if ($minutes === null) {
            return null;
        }

        return $minutes >= 60 ? intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m' : $minutes.'m';
    }
}
