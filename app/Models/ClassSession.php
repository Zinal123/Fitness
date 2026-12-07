<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One dated occurrence of a class. Members book a session, not the class.
 */
class ClassSession extends Model
{
    use Auditable, HasFactory;

    protected $fillable = ['gym_class_id', 'starts_at', 'ends_at', 'capacity', 'cancelled_at', 'cancel_reason'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'capacity' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    public function gymClass(): BelongsTo
    {
        return $this->belongsTo(GymClass::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class);
    }

    public function auditLabel(): string
    {
        return "Session #{$this->getKey()} ({$this->gymClass?->name} on {$this->starts_at?->format('d M Y H:i')})";
    }

    public function getSeatsAttribute(): int
    {
        return (int) ($this->capacity ?? $this->gymClass->capacity);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->lte(now());
    }

    /** Places taken: booked, plus those who came or did not show. Waitlisted and cancelled do not use a place. */
    public function takenCount(): int
    {
        return $this->bookings()->whereIn('status', ClassBooking::HOLDING)->count();
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>', now());
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
