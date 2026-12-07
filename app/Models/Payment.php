<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money received for a membership, at the desk or online. One row per attempt to pay;
 * only "paid" rows count as income and have a receipt number.
 */
class Payment extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const METHOD_ONLINE = 'online';

    /** Shown in lists. Staff can pick the first five; "online" is only ever set by the gateway flow. */
    public const METHODS = [
        'cash' => 'Cash',
        'upi' => 'UPI',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
        self::METHOD_ONLINE => 'Online',
    ];

    protected $fillable = [
        'customer_id',
        'membership_id',
        'plan_id',
        'promo_code_id',
        'created_by',
        'amount',
        'discount_amount',
        'currency',
        'method',
        'status',
        'description',
        'starts_on',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'failure_reason',
        'receipt_number',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'starts_on' => 'date',
        'paid_at' => 'datetime',
    ];

    // Gateway identifiers say nothing a person needs in the audit log.
    protected array $auditExcept = ['gateway_order_id', 'gateway_payment_id'];

    // Store a plain "Y-m-d" date (not "Y-m-d 00:00:00") so date comparisons behave the same on every database.
    public function setStartsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['starts_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'plan_id');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('refunded_at')->orderBy('id');
    }

    /** Money already paid back for this payment. */
    public function getRefundedAmountAttribute(): float
    {
        return round((float) ($this->relationLoaded('refunds') ? $this->refunds->sum('amount') : $this->refunds()->sum('amount')), 2);
    }

    /** What can still be paid back. */
    public function getRefundableAmountAttribute(): float
    {
        return $this->isPaid() ? max(0.0, round((float) $this->amount - $this->refunded_amount, 2)) : 0.0;
    }

    /** null (nothing refunded), "partial" or "full". The payment itself stays "paid": it was income on its day. */
    public function getRefundStateAttribute(): ?string
    {
        if ($this->refunded_amount <= 0) {
            return null;
        }

        return $this->refundable_amount <= 0 ? 'full' : 'partial';
    }

    public function auditLabel(): string
    {
        return 'Payment #'.$this->getKey().' ('.Money::format($this->amount).', '.$this->status.')';
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isOnline(): bool
    {
        return $this->method === self::METHOD_ONLINE;
    }

    public function getFormattedAmountAttribute(): string
    {
        return Money::format($this->amount);
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? ucfirst(str_replace('_', ' ', (string) $this->method));
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    public function scopeVisibleToStaff(Builder $query): Builder
    {
        // Abandoned checkouts are noise; staff see money received and online attempts that failed.
        return $query->whereIn('status', [self::STATUS_PAID, self::STATUS_FAILED]);
    }
}
