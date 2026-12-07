<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feedback or a complaint a member sent to the gym. Staff reply and set the status; the member can answer until it is closed.
 */
class FeedbackTicket extends Model
{
    use Auditable;

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    /** @var array<string, string> */
    public const STATUSES = [
        self::OPEN => 'Open',
        self::IN_PROGRESS => 'In progress',
        self::RESOLVED => 'Resolved',
        self::CLOSED => 'Closed',
    ];

    /** @var array<string, string> */
    public const KINDS = ['feedback' => 'Feedback', 'complaint' => 'Complaint'];

    /** A member may have this many tickets that are not closed at the same time. */
    public const MAX_ACTIVE_PER_MEMBER = 10;

    /** A thread stops accepting replies after this many (spam guard). */
    public const MAX_REPLIES = 200;

    protected $table = 'feedback_tickets';

    // The audit log says that a ticket changed, never what it says.
    protected bool $auditRedactAll = true;

    protected $fillable = ['customer_id', 'kind', 'subject', 'body', 'status', 'last_reply_from', 'last_reply_at', 'resolved_at', 'handled_by'];

    protected $casts = [
        'subject' => 'encrypted',
        'body' => 'encrypted',
        'last_reply_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by')->withTrashed();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(FeedbackReply::class, 'ticket_id')->orderBy('id');
    }

    public function auditLabel(): string
    {
        return "Feedback #{$this->getKey()} of customer #{$this->customer_id}";
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function getKindLabelAttribute(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    /** Open or in progress, and the member wrote last: the gym owes an answer. */
    public function awaitsStaff(): bool
    {
        return in_array($this->status, [self::OPEN, self::IN_PROGRESS], true) && $this->last_reply_from === 'member';
    }

    public function scopeNotClosed(Builder $query): Builder
    {
        return $query->where('status', '!=', self::CLOSED);
    }

    public function scopeAwaitingStaff(Builder $query): Builder
    {
        return $query->whereIn('status', [self::OPEN, self::IN_PROGRESS])->where('last_reply_from', 'member');
    }
}
