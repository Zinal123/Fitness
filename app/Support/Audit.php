<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes entries to the audit log. Failing to write one must never break what the user was doing,
 * so errors are reported (to the normal log) and swallowed.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $changes  {"field": [old, new]} or any small JSON-able summary
     */
    public static function record(string $action, ?Model $subject = null, ?string $description = null, array $changes = [], ?int $userId = null): ?AuditLog
    {
        if (! self::enabled()) {
            return null;
        }

        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            return AuditLog::create([
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'subject_type' => $subject ? $subject->getMorphClass() : null,
                'subject_id' => $subject?->getKey(),
                'description' => mb_substr($description ?? $action, 0, 255),
                'changes' => $changes ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Like record(), but skips it if the same person already logged the same action on the same subject
     * in the last $minutes. Used for "viewed" events so refreshing a page does not flood the log.
     */
    public static function recordOnce(string $action, Model $subject, string $description, int $minutes = 10): ?AuditLog
    {
        if (! self::enabled()) {
            return null;
        }

        $recent = AuditLog::query()
            ->where('action', $action)
            ->where('user_id', Auth::id())
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->exists();

        return $recent ? null : self::record($action, $subject, $description);
    }

    /** Console work (seeders, migrations, backups) is not user activity, so it is not logged. */
    private static function enabled(): bool
    {
        return ! app()->runningInConsole() || app()->runningUnitTests();
    }
}
