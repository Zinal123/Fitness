<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step login with an authenticator app (standard 6-digit codes that change every 30 seconds).
 *
 * Storage: the secret is encrypted; recovery codes are stored only as SHA-256 hashes of high-entropy
 * random codes, and each one works once. A code that was accepted can never be used a second time.
 */
class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(private Google2FA $google2fa)
    {
    }

    /** Start (or restart) setup: a fresh secret that is not enforced until the user confirms a code. */
    public function startSetup(User $user): string
    {
        $secret = $this->google2fa->generateSecretKey(32);

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestamp' => null,
        ])->save();

        return $secret;
    }

    /** The otpauth:// link the authenticator app reads from the QR code. */
    public function otpAuthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('gym.two_factor.issuer'), $user->email, $secret);
    }

    /** Inline SVG of the QR code (generated here, so the secret never leaves the server). */
    public function qrSvg(User $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd()));

        return $writer->writeString($this->otpAuthUrl($user, $secret));
    }

    /**
     * Finish setup by proving the app works. Returns the recovery codes (shown once), or null if the code was wrong.
     *
     * @return array<int, string>|null
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
            return null;
        }

        if (! $this->acceptCode($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /** Check a code from the app. Valid for the current 30 s step (± one step for clock drift), and only once. */
    public function verifyCode(User $user, string $code): bool
    {
        return $user->hasTwoFactorEnabled() && $this->acceptCode($user, $code);
    }

    /** @return array<int, string> the new codes, in plain text, to show once */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODE_COUNT))
            ->map(fn () => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)))
            ->all();

        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return $codes;
    }

    /** Use one recovery code. It stops working immediately. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hash($code);
        $stored = $user->two_factor_recovery_codes ?? [];

        foreach ($stored as $i => $candidate) {
            if (hash_equals($candidate, $hash)) {
                unset($stored[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($stored)])->save();

                return true;
            }
        }

        return false;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestamp' => null,
        ])->save();
    }

    private function acceptCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', (string) $code)) {
            return false;
        }

        // verifyKeyNewer only accepts a code from a later time-step than the last one used: no replays.
        // The "last used" value must never be null: with null the library answers a bare `true` instead of the
        // step that matched, and we would store a meaningless 1 and let the same code be used again.
        $step = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_timestamp ?? 0, 1);

        if (! is_int($step)) {
            return false;
        }

        $user->forceFill(['two_factor_last_timestamp' => $step])->save();

        return true;
    }

    private function hash(string $code): string
    {
        // Recovery codes are 10 random characters, so a fast hash is fine; dashes/case/spacing are ignored.
        return hash('sha256', Str::lower(str_replace(['-', ' '], '', $code)));
    }
}
