<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's request to pause or cancel their membership, or to be refunded. Staff approve or decline it;
 * the member can withdraw it while it waits.
 */
class MembershipRequest extends Model
{
    use Auditable;

    public const PAUSE = 'pause';

    public const CANCEL = 'cancel';

    public const REFUND = 'refund';

    /** @var array<string, string> */
    public const TYPES = [
        self::PAUSE => 'Pause my membership',
        self::CANCEL => 'Cancel my membership',
        self::REFUND => 'Refund a payment',
    ];

    public const PENDING = 'pending';

    /** Taken by a staff member who is carrying it out right now. */
    public const PROCESSING = 'processing';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** @var array<string, string> */
    public const STATUSES = [
        self::PENDING => 'Waiting for the gym',
        self::PROCESSING => 'Being processed',
        self::APPROVED => 'Approved',
        self::DECLINED => 'Declined',
        self::WITHDRAWN => 'Withdrawn',
    ];

    // The audit log says that a request changed, never what it says.
    protected bool $auditRedactAll = true;

    protected $fillable = [
        'customer_id', 'type', 'membership_id', 'payment_id', 'starts_on', 'days', 'amount', 'reason',
        'status', 'decided_by', 'decided_at', 'staff_note', 'refund_id',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'days' => 'integer',
        'amount' => 'decimal:2',
        'reason' => 'encrypted',
        'staff_note' => 'encrypted',
        'decided_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function auditLabel(): string
    {
        return "Membership request #{$this->getKey()} of customer #{$this->customer_id}";
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }
}
