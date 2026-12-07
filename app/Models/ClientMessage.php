<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message a trainer or admin sent to one client. The client reads it in "My messages" and gets it by email too.
 */
class ClientMessage extends Model
{
    use Auditable;

    public const MAX_LENGTH = 1000;

    protected $fillable = ['customer_id', 'sender_id', 'title', 'broadcast_id', 'body', 'emailed_at', 'read_at'];

    protected $casts = [
        'body' => 'encrypted',
        'emailed_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    // The audit log says that a message was sent, never what it says.
    protected bool $auditRedactAll = true;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    /** The announcement this came from (null for a trainer's own message). */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Message #{$this->getKey()} to customer #{$this->customer_id}";
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    /**
     * Ready-made texts a trainer can start from (they are put in the box and can be changed before sending).
     *
     * @return array<string, array{label: string, text: string}>
     */
    public static function starters(string $name): array
    {
        $first = explode(' ', trim($name))[0] ?: 'there';

        return [
            'missed' => ['label' => 'We have not seen you', 'text' => "Hi {$first}, we have not seen you at the gym for a while. Is everything alright? Let me know if I should change your plan to make it easier to fit in."],
            'encourage' => ['label' => 'Well done', 'text' => "Well done, {$first}! You have been training really consistently. Keep it up, the results will show."],
            'reminder' => ['label' => 'Plan reminder', 'text' => "Hi {$first}, a reminder to follow your workout plan this week. Tick off each exercise as you finish it so I can see how you are doing."],
        ];
    }
}
