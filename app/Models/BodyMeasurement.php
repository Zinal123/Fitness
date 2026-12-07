<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One day's weight and body measurements for a customer. Entered by the customer themselves.
 */
class BodyMeasurement extends Model
{
    use Auditable, HasFactory;

    /** field => label, unit and the sane range accepted on the form. Order is the order on the form. */
    public const FIELDS = [
        'weight_kg' => ['label' => 'Weight', 'unit' => 'kg', 'min' => 20, 'max' => 400],
        'body_fat_pct' => ['label' => 'Body fat', 'unit' => '%', 'min' => 2, 'max' => 70],
        'chest_cm' => ['label' => 'Chest', 'unit' => 'cm', 'min' => 30, 'max' => 250],
        'waist_cm' => ['label' => 'Waist', 'unit' => 'cm', 'min' => 30, 'max' => 250],
        'hips_cm' => ['label' => 'Hips', 'unit' => 'cm', 'min' => 30, 'max' => 250],
        'arm_cm' => ['label' => 'Arm', 'unit' => 'cm', 'min' => 10, 'max' => 100],
        'thigh_cm' => ['label' => 'Thigh', 'unit' => 'cm', 'min' => 20, 'max' => 150],
    ];

    protected $fillable = ['customer_id', 'measured_on', 'weight_kg', 'body_fat_pct', 'chest_cm', 'waist_cm', 'hips_cm', 'arm_cm', 'thigh_cm', 'notes'];

    protected $casts = [
        'measured_on' => 'date',
        'weight_kg' => 'float',
        'body_fat_pct' => 'float',
        'chest_cm' => 'float',
        'waist_cm' => 'float',
        'hips_cm' => 'float',
        'arm_cm' => 'float',
        'thigh_cm' => 'float',
    ];

    // Body data is personal health information: the audit log says which fields changed, never the figures.
    protected bool $auditRedactAll = true;

    // Store a plain "Y-m-d" date so comparisons behave the same on every database.
    public function setMeasuredOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['measured_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Body measurement #{$this->getKey()} (customer #{$this->customer_id}, {$this->measured_on?->format('d M Y')})";
    }
}
