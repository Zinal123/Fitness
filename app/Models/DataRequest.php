<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's request to have their account and personal data erased, and what the gym did about it.
 */
class DataRequest extends Model
{
    use Auditable;

    /** The log says that something changed, never what was written. */
    protected bool $auditRedactAll = true;

    public const PENDING = 'pending';

    /** Claimed by a staff member while the data is being erased, so it cannot be done twice. */
    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** @var array<string, string> */
    public const STATUSES = [
        self::PENDING => 'Waiting',
        self::PROCESSING => 'Being erased',
        self::COMPLETED => 'Erased',
        self::DECLINED => 'Declined',
        self::WITHDRAWN => 'Withdrawn',
    ];

    protected $fillable = ['customer_id', 'reason', 'status', 'staff_note', 'billing_name', 'decided_by', 'decided_at', 'summary'];

    protected $casts = [
        'reason' => 'encrypted',
        'staff_note' => 'encrypted',
        // The name behind the receipts, kept for the accounts only when there are payments.
        'billing_name' => 'encrypted',
        'decided_at' => 'datetime',
        'summary' => 'array',
    ];

    protected $hidden = ['billing_name'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('status', [self::PENDING, self::PROCESSING]);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
