<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One system notice in a member's in-app notifications (membership ending, class reminder, a penalty ...).
 * Messages written by people are in ClientMessage. Not audited: the thing it reports is already logged.
 */
class MemberNotice extends Model
{
    protected $fillable = ['user_id', 'key', 'title', 'body', 'url', 'notified_at', 'read_at'];

    protected $casts = [
        'notified_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }
}
