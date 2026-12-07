<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's place (or waitlist spot) in a class session.
 */
class ClassBooking extends Model
{
    use Auditable, HasFactory;

    public const BOOKED = 'booked';

    public const WAITLISTED = 'waitlisted';

    public const CANCELLED = 'cancelled';

    public const ATTENDED = 'attended';

    public const NO_SHOW = 'no_show';

    /** Statuses that use up a place in the session. */
    public const HOLDING = [self::BOOKED, self::ATTENDED, self::NO_SHOW];

    /** Statuses where the member still wants to take part (and cannot book the same session again). */
    public const LIVE = [self::BOOKED, self::WAITLISTED];

    protected $fillable = [
        'class_session_id', 'customer_id', 'status', 'booked_by', 'queued_at',
        'cancelled_at', 'late_cancel', 'attended_at', 'reminder_sent_at',
    ];

    protected $casts = [
        'queued_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'attended_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'late_cancel' => 'boolean',
    ];

    // The reminder stamp is bookkeeping, not something a person changed.
    protected array $auditExcept = ['reminder_sent_at'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Class booking #{$this->getKey()} (session #{$this->class_session_id}, {$this->status})";
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', self::LIVE);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::NO_SHOW => 'No-show',
            default => ucfirst($this->status),
        };
    }
}
