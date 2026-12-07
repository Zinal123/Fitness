<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a new member gives at sign-up for staff to check. Personal data: the audit log says which fields
 * changed, never their values, and the three files sit on the private disk (served only to authorised staff).
 */
class KycDetail extends Model
{
    use Auditable;

    protected bool $auditRedactAll = true;

    /** Files are kept here (storage/app/kyc), not on the public disk. */
    public const DISK = 'local';

    /** @var array<string, string> */
    public const ID_TYPES = [
        'aadhaar' => 'Aadhaar card',
        'pan' => 'PAN card',
        'passport' => 'Passport',
        'driving_licence' => 'Driving licence',
        'voter_id' => 'Voter ID',
    ];

    /** @var array<string, string> */
    public const MARITAL = [
        'single' => 'Single',
        'married' => 'Married',
    ];

    /** The three stored files: what staff ask for in the link, and the column that holds the path. @var array<string, string> */
    public const FILES = [
        'id' => 'id_proof_path',
        'photo' => 'photo_path',
        'signature' => 'signature_path',
    ];

    protected $fillable = [
        'user_id',
        'id_type',
        'id_proof_path',
        'photo_path',
        'signature_path',
        'emergency_contact_name',
        'emergency_contact_phone',
        'marital_status',
        'biometric_consent',
        'biometric_consented_at',
    ];

    protected $casts = [
        'biometric_consent' => 'boolean',
        'biometric_consented_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<int, string> what is still missing, in words for the person reading */
    public function missing(): array
    {
        $needed = [
            'ID type' => $this->id_type,
            'ID proof' => $this->id_proof_path,
            'photo' => $this->photo_path,
            'signature' => $this->signature_path,
            'emergency contact name' => $this->emergency_contact_name,
            'emergency contact number' => $this->emergency_contact_phone,
            'married status' => $this->marital_status,
            'biometric consent' => $this->biometric_consent ? '1' : null,
        ];

        return array_keys(array_filter($needed, fn ($value) => $value === null || $value === ''));
    }

    public function isComplete(): bool
    {
        return $this->missing() === [];
    }

    public function getIdTypeLabelAttribute(): ?string
    {
        return self::ID_TYPES[$this->id_type] ?? null;
    }

    public function getMaritalLabelAttribute(): ?string
    {
        return self::MARITAL[$this->marital_status] ?? null;
    }
}
