<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A penalty a staff member issued to a member for breaking a rule. The member acknowledges it (and may answer);
 * staff can waive it with a reason. The text fields are encrypted at rest.
 */
class Penalty extends Model
{
    use Auditable;

    public const ISSUED = 'issued';

    public const ACKNOWLEDGED = 'acknowledged';

    public const WAIVED = 'waived';

    /** @var array<string, string> */
    public const STATUSES = [
        self::ISSUED => 'Waiting for the member',
        self::ACKNOWLEDGED => 'Acknowledged',
        self::WAIVED => 'Waived',
    ];

    /** The proof file is kept here (storage/app/penalties), never on a public link. */
    public const PROOF_DISK = 'local';

    // The audit log says that a penalty changed, never what it says.
    protected bool $auditRedactAll = true;

    protected $fillable = [
        'customer_id', 'rule_id', 'rule_title', 'issued_by', 'reason', 'amount', 'proof_path', 'status',
        'acknowledged_at', 'member_response', 'waived_at', 'waived_by', 'waive_reason',
    ];

    protected $casts = [
        'reason' => 'encrypted',
        'member_response' => 'encrypted',
        'waive_reason' => 'encrypted',
        'amount' => 'decimal:2',
        'acknowledged_at' => 'datetime',
        'waived_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(GymRule::class, 'rule_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }

    public function waiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Penalty #{$this->getKey()} of customer #{$this->customer_id}";
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** Still needs the member's acknowledgement. */
    public function awaitsMember(): bool
    {
        return $this->status === self::ISSUED;
    }

    public function scopeAwaitingMember(Builder $query): Builder
    {
        return $query->where('status', self::ISSUED);
    }
}
