<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Jobs\SendBroadcast;
use App\Models\Broadcast;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The gym's emergency switches: close the app to members, sign everybody out, maintenance mode, and a notice shown on every page.
 * The state lives in gym_settings (see GymSettings); every change is written to the audit log.
 */
class GlobalControls
{
    public const DEFAULT_MEMBERS_MESSAGE = 'The gym is closed for members right now. Please check back later or speak to the front desk.';

    public const DEFAULT_MAINTENANCE_MESSAGE = 'We are making some improvements and will be back shortly. Thank you for your patience.';

    /** The notice is shown on every page, so keep it short. */
    public const NOTICE_MAX = 300;

    public function __construct(private GymSettings $settings)
    {
    }

    // ---- state ---------------------------------------------------------------------------------------------

    public function membersBlocked(): bool
    {
        return (bool) $this->settings->get('controls.members_blocked');
    }

    public function membersMessage(): string
    {
        return $this->settings->get('controls.members_message') ?: self::DEFAULT_MEMBERS_MESSAGE;
    }

    public function maintenance(): bool
    {
        return (bool) $this->settings->get('controls.maintenance');
    }

    public function maintenanceMessage(): string
    {
        return $this->settings->get('controls.maintenance_message') ?: self::DEFAULT_MAINTENANCE_MESSAGE;
    }

    public function notice(): ?string
    {
        return $this->settings->get('controls.notice') ?: null;
    }

    // ---- actions -------------------------------------------------------------------------------------------

    /** Members cannot use the app (staff are not affected). They see the message on a closed page. */
    public function blockMembers(bool $on, ?string $message, User $by): void
    {
        $this->settings->setMany(['controls.members_blocked' => $on, 'controls.members_message' => $on ? $this->clean($message) : null]);

        Audit::record($on ? 'controls.members_blocked' : 'controls.members_unblocked', null, $on ? 'All members were blocked from the app' : 'Members can use the app again', [], $by->id);
    }

    /** Only people allowed to manage the controls, and super-admins, can use the app. Everybody else sees the maintenance page. */
    public function setMaintenance(bool $on, ?string $message, User $by): void
    {
        $this->settings->setMany(['controls.maintenance' => $on, 'controls.maintenance_message' => $on ? $this->clean($message) : null]);

        Audit::record($on ? 'controls.maintenance_on' : 'controls.maintenance_off', null, $on ? 'Maintenance mode switched on' : 'Maintenance mode switched off', [], $by->id);
    }

    /**
     * Signs people out of every browser and app. Older sign-ins stop working at their next request and API tokens are revoked.
     * The person doing it stays signed in.
     *
     * @param  'members'|'everyone'  $scope
     * @return int how many accounts were signed out
     */
    public function forceLogout(string $scope, User $by, ?\Illuminate\Contracts\Session\Session $session = null): int
    {
        $query = $scope === 'everyone' ? User::query() : User::query()->role(RoleName::Customer->value);
        $ids = (clone $query)->select('users.id');

        $count = DB::transaction(function () use ($query, $ids) {
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $ids)->delete();
            }

            return $query->update(['sessions_revoked_at' => now(), 'remember_token' => null]);
        });

        // Whoever pressed the button keeps their own session.
        $session?->put(\App\Http\Middleware\EnsureUserIsActive::SIGNED_IN_AT, now()->timestamp);

        Audit::record('controls.force_logout', null, "Everyone ({$scope}) was signed out: {$count} account(s)", ['scope' => [null, $scope], 'accounts' => [null, $count]], $by->id);

        return $count;
    }

    /**
     * Puts a notice on top of every page. Optionally also sends it to every member as an announcement (inbox and email) right now.
     *
     * @return bool whether an announcement was sent
     */
    public function postNotice(string $text, bool $alsoAnnounce, User $by): bool
    {
        $text = trim($text);

        $this->settings->setMany(['controls.notice' => $text, 'controls.notice_at' => now()->toIso8601String()]);

        Audit::record('controls.notice_posted', null, 'An emergency notice was posted'.($alsoAnnounce ? ' and sent to every member' : ''), [], $by->id);

        if (! $alsoAnnounce) {
            return false;
        }

        $broadcasts = app(BroadcastService::class);

        if ($broadcasts->count('all') === 0) {
            return false;
        }

        $broadcast = Broadcast::create([
            'created_by' => $by->id,
            'title' => 'Important notice from the gym',
            'body' => $text,
            'audience' => 'all',
            'send_email' => true,
            'status' => 'scheduled',
            'scheduled_at' => now(),
        ]);

        SendBroadcast::dispatch($broadcast);

        return true;
    }

    public function clearNotice(User $by): void
    {
        $this->settings->setMany(['controls.notice' => null, 'controls.notice_at' => null]);

        Audit::record('controls.notice_cleared', null, 'The emergency notice was taken down', [], $by->id);
    }

    private function clean(?string $message): ?string
    {
        $message = trim((string) $message);

        return $message === '' ? null : mb_substr($message, 0, 300);
    }
}
