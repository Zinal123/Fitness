<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in a feedback thread, from the member or from staff. Encrypted at rest. */
class FeedbackReply extends Model
{
    protected $fillable = ['ticket_id', 'user_id', 'from_staff', 'body'];

    protected $casts = [
        'body' => 'encrypted',
        'from_staff' => 'boolean',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(FeedbackTicket::class, 'ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
