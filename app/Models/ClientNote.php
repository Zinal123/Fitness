<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staff-only note about a client: what happened in a session, an injury seen, a goal reached.
 * Shared by every trainer who works with the client, so nothing is lost when the trainer changes.
 */
class ClientNote extends Model
{
    use Auditable;

    /** @var array<string, string> type => label */
    public const TYPES = [
        'session' => 'Session note',
        'injury' => 'Injury or limitation',
        'goal' => 'Goal reached',
        'general' => 'General',
    ];

    protected $fillable = ['customer_id', 'author_id', 'type', 'noted_on', 'body'];

    protected $casts = [
        'noted_on' => 'date',
        // Notes often describe injuries: encrypted at rest, like the cycle details.
        'body' => 'encrypted',
    ];

    // The audit log says that a note was written or changed, never what it says.
    protected bool $auditRedactAll = true;

    // Store a plain "Y-m-d" date so comparisons behave the same on every database.
    public function setNotedOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['noted_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Note #{$this->getKey()} about customer #{$this->customer_id}";
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
