<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Proof that an expiry reminder went out, so the daily job never emails the same member twice for the same end date.
 */
class MembershipReminder extends Model
{
    public $timestamps = false;

    protected $fillable = ['membership_id', 'days_before', 'ends_on', 'sent_at'];

    protected $casts = [
        'days_before' => 'integer',
        'ends_on' => 'date',
        'sent_at' => 'datetime',
    ];

    // Plain "Y-m-d" date (not "Y-m-d 00:00:00"), like on memberships, so the lookup by end date matches on every database.
    public function setEndsOnAttribute(Carbon|string|null $value): void
    {
        $this->attributes['ends_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }
}
