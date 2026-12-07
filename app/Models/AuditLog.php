<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the permanent record of who did what. Entries are only ever added (and pruned by age).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** "user.updated" => "User" */
    public function getAreaAttribute(): string
    {
        return ucfirst(str_replace('_', ' ', explode('.', $this->action)[0]));
    }

    /** Tailwind classes for the action badge. */
    public function getBadgeAttribute(): string
    {
        return match (true) {
            str_ends_with($this->action, 'deleted'), str_contains($this->action, 'failed'), str_contains($this->action, 'cancelled') => 'bg-red-100 text-red-700',
            str_ends_with($this->action, 'created'), str_contains($this->action, 'sold') => 'bg-green-100 text-green-700',
            str_contains($this->action, 'cycle'), str_contains($this->action, 'override') => 'bg-amber-100 text-amber-800',
            default => 'bg-gray-100 text-gray-700',
        };
    }
}
