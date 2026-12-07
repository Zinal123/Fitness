<?php

namespace App\Services;

use App\Models\KycDetail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Saves the sign-up details a member gives (ID proof, photo, signature, emergency contact, married status,
 * biometric consent). Files go to the private disk under random names; a replaced file is deleted.
 */
class KycDetailsService
{
    /** Largest signature picture, in bytes, after decoding. */
    public const SIGNATURE_MAX_BYTES = 300 * 1024;

    /** The PNG file signature every real PNG starts with. */
    private const PNG_MAGIC = "\x89PNG\r\n\x1a\n";

    /** Whether staff need these details before they may approve (and the member before they send it again). */
    public static function required(): bool
    {
        return (bool) config('gym.kyc.documents_required');
    }

    /**
     * @param  array<string, mixed>  $data  validated text fields (id_type, emergency_*, marital_status, biometric_consent)
     * @param  string|null  $signature  "data:image/png;base64,..." drawn on screen (null = keep the saved one)
     */
    public function save(User $member, array $data, ?UploadedFile $idProof, ?UploadedFile $photo, ?string $signature): KycDetail
    {
        return DB::transaction(function () use ($member, $data, $idProof, $photo, $signature) {
            $detail = $member->kycDetail ?? new KycDetail(['user_id' => $member->id]);
            $old = [];

            $detail->fill([
                'id_type' => $data['id_type'] ?? $detail->id_type,
                'emergency_contact_name' => $data['emergency_contact_name'] ?? $detail->emergency_contact_name,
                'emergency_contact_phone' => $data['emergency_contact_phone'] ?? $detail->emergency_contact_phone,
                'marital_status' => $data['marital_status'] ?? $detail->marital_status,
            ]);

            $consent = (bool) ($data['biometric_consent'] ?? false);

            if ($consent && ! $detail->biometric_consent) {
                $detail->biometric_consented_at = now();
            }

            $detail->biometric_consent = $consent;

            foreach ([
                'id_proof_path' => $idProof,
                'photo_path' => $photo,
            ] as $column => $file) {
                if ($file) {
                    $old[] = $detail->{$column};
                    $detail->{$column} = $file->storeAs($this->folder($member), $this->randomName($file->getClientOriginalExtension()), KycDetail::DISK);
                }
            }

            if ($signature !== null && $signature !== '') {
                $old[] = $detail->signature_path;
                $detail->signature_path = $this->storeSignature($member, $signature);
            }

            $detail->save();

            foreach (array_filter($old) as $path) {
                Storage::disk(KycDetail::DISK)->delete($path);
            }

            $member->setRelation('kycDetail', $detail);

            return $detail;
        });
    }

    /** True when the text really is a PNG picture of a sensible size (checked again here, not only in the form rules). */
    public static function isValidSignature(?string $dataUrl): bool
    {
        $bytes = self::decodeSignature($dataUrl);

        return $bytes !== null && strlen($bytes) <= self::SIGNATURE_MAX_BYTES && str_starts_with($bytes, self::PNG_MAGIC);
    }

    private static function decodeSignature(?string $dataUrl): ?string
    {
        if (! is_string($dataUrl) || ! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return null;
        }

        $bytes = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);

        return $bytes === false ? null : $bytes;
    }

    private function storeSignature(User $member, string $dataUrl): string
    {
        $bytes = self::decodeSignature($dataUrl);

        abort_unless($bytes !== null && self::isValidSignature($dataUrl), 422, 'The signature is not a valid picture.');

        $path = $this->folder($member).'/'.$this->randomName('png');
        Storage::disk(KycDetail::DISK)->put($path, $bytes);

        return $path;
    }

    private function folder(User $member): string
    {
        return 'kyc/'.$member->id;
    }

    private function randomName(?string $extension): string
    {
        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $extension)) ?: 'bin';

        return bin2hex(random_bytes(16)).'.'.$extension;
    }
}
