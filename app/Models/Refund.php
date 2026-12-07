<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money paid back to a customer against one payment. Never edited or deleted: a mistake is corrected by the accountant, not erased.
 */
class Refund extends Model
{
    use Auditable;

    /** The method value for money Razorpay sends back to the customer's own card, UPI or bank. */
    public const METHOD_GATEWAY = 'razorpay';

    protected $fillable = [
        'payment_id',
        'customer_id',
        'amount',
        'method',
        'reason',
        'gateway_refund_id',
        'gateway_status',
        'membership_cancelled',
        'refunded_by',
        'refunded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'membership_cancelled' => 'boolean',
        'refunded_at' => 'datetime',
    ];

    protected array $auditExcept = ['gateway_refund_id', 'gateway_status'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return 'Refund #'.$this->getKey().' of '.Money::format($this->amount).' (payment #'.$this->payment_id.')';
    }

    public function isGateway(): bool
    {
        return $this->method === self::METHOD_GATEWAY;
    }

    public function getMethodLabelAttribute(): string
    {
        return $this->isGateway() ? 'Back to the customer through Razorpay' : (Payment::METHODS[$this->method] ?? ucfirst(str_replace('_', ' ', $this->method)));
    }
}
