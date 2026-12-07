<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An announcement to a group of members. Each recipient gets a row in client_messages (their inbox),
 * which is also where "emailed" and "read" are counted from.
 */
class Broadcast extends Model
{
    public const TITLE_MAX = 120;

    public const BODY_MAX = 2000;

    public const STATUSES = ['scheduled' => 'Scheduled', 'sending' => 'Sending', 'sent' => 'Sent', 'cancelled' => 'Cancelled', 'failed' => 'Failed'];

    protected $fillable = ['created_by', 'title', 'body', 'audience', 'trainer_id', 'send_email', 'status', 'scheduled_at', 'started_at', 'sent_at', 'recipients_count'];

    protected $casts = [
        'send_email' => 'boolean',
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'sent_at' => 'datetime',
        'recipients_count' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ClientMessage::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** Adds how many recipients were emailed and how many have read it. */
    public function scopeWithDeliveryCounts($query)
    {
        return $query->withCount([
            'messages as emailed_count' => fn ($q) => $q->whereNotNull('emailed_at'),
            'messages as read_count' => fn ($q) => $q->whereNotNull('read_at'),
        ]);
    }
}
