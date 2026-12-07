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
 * A discount code a customer types at checkout (or staff types at the desk).
 */
class PromoCode extends Model
{
    use Auditable;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const TYPES = [
        self::TYPE_PERCENT => 'Percentage off',
        self::TYPE_FIXED => 'Fixed amount off',
    ];

    protected $fillable = [
        'code',
        'description',
        'type',
        'value',
        'max_discount',
        'plan_id',
        'starts_on',
        'expires_on',
        'max_uses',
        'max_uses_per_customer',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'starts_on' => 'date',
        'expires_on' => 'date',
        'max_uses' => 'integer',
        'max_uses_per_customer' => 'integer',
        'is_active' => 'boolean',
    ];

    /** "  summer10 " and "SUMMER10" are the same code. */
    public static function normalize(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    public function setCodeAttribute(?string $value): void
    {
        $this->attributes['code'] = self::normalize($value);
    }

    // Store plain "Y-m-d" dates so comparisons behave the same on every database.
    public function setStartsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['starts_on'] = $value ? Carbon::parse($value)->toDateString() : null;
    }

    public function setExpiresOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['expires_on'] = $value ? Carbon::parse($value)->toDateString() : null;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromoRedemption::class);
    }

    public function auditLabel(): string
    {
        return "Promo code {$this->code}";
    }

    /** Short description of the offer, e.g. "20% off (up to ₹500)" or "₹200 off". */
    public function getOfferLabelAttribute(): string
    {
        if ($this->type === self::TYPE_PERCENT) {
            $label = rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.').'% off';

            return $this->max_discount !== null ? $label.' (up to '.Money::format($this->max_discount).')' : $label;
        }

        return Money::format($this->value).' off';
    }

    /** Where the code stands today: active, scheduled, expired, used_up or inactive. */
    public function getStateAttribute(): string
    {
        $today = Membership::today();
        // Lists load the count with the codes; one code on its own asks.
        $uses = $this->redemptions_count ?? $this->redemptions()->count();

        return match (true) {
            ! $this->is_active => 'inactive',
            $this->starts_on !== null && $this->starts_on->gt($today) => 'scheduled',
            $this->expires_on !== null && $this->expires_on->lt($today) => 'expired',
            $this->max_uses !== null && $uses >= $this->max_uses => 'used_up',
            default => 'active',
        };
    }

    /** Rupees off a price, never more than the price itself. */
    public function discountFor(float|string $price): float
    {
        $price = (float) $price;

        $discount = $this->type === self::TYPE_PERCENT
            ? $price * (float) $this->value / 100
            : (float) $this->value;

        if ($this->type === self::TYPE_PERCENT && $this->max_discount !== null) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(min($discount, $price), 2);
    }

    public function scopeForCode(Builder $query, ?string $code): Builder
    {
        return $query->where('code', self::normalize($code));
    }
}
