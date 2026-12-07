<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserService
{
    /**
     * Ids that came from an HTML form are text ("3"). The permission library reads text as a role *name*
     * and fails with "There is no role named `3`", so they must be real integers before they reach it.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    public static function ids(array $ids): array
    {
        return array_values(array_map('intval', $ids));
    }

    /**
     * @param  array<string, mixed>  $data  validated attributes (+ optional "roles" => ids)
     */
    public function create(array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($data, $avatar) {
            $roles = self::ids($data['roles'] ?? []);
            unset($data['roles'], $data['avatar']);

            if ($avatar) {
                $data['avatar'] = $avatar->store('avatars', 'public');
            }

            // Created by staff who know this person: no verification email needed.
            $user = (new User($data))->forceFill(['email_verified_at' => now()]);
            $user->save();
            $user->syncRoles($roles);
            $user->load('roles');
            $this->dropTrainerUnlessCustomer($user);

            Audit::record('user.roles_set', $user, "{$user->auditLabel()} created with roles: ".$user->roles->pluck('name')->implode(', '), ['roles' => [[], $user->roles->pluck('name')->all()]]);

            return $user;
        });
    }

    /**
     * Signs the person out of every browser and app: older web sign-ins stop working at their next request
     * and every API token is revoked. Signing in again afterwards works normally.
     */
    public function forceLogout(User $user): void
    {
        $user->forceFill(['sessions_revoked_at' => now(), 'remember_token' => null])->saveQuietly();
        $user->tokens()->delete();
    }

    /** Blocks the account (cannot sign in) and signs it out everywhere. */
    public function block(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->update(['is_active' => false]);
            $this->forceLogout($user);
        });
    }

    public function unblock(User $user): void
    {
        $user->update(['is_active' => true]);
    }

    /** Only customers have a trainer; if the person is not (or stops being) one, the link goes. */
    private function dropTrainerUnlessCustomer(User $user): void
    {
        if ($user->trainer_id !== null && ! $user->hasRole(RoleName::Customer->value)) {
            $user->update(['trainer_id' => null]);
        }
    }

    /**
     * @param  array<string, mixed>  $data  validated attributes (+ optional "roles" => ids)
     */
    public function update(User $user, array $data, ?UploadedFile $avatar = null, bool $removeAvatar = false): User
    {
        return DB::transaction(function () use ($user, $data, $avatar, $removeAvatar) {
            $roles = isset($data['roles']) ? self::ids($data['roles']) : null;
            unset($data['roles'], $data['avatar']);

            // Blank password on edit means "keep the current one".
            if (empty($data['password'])) {
                unset($data['password']);
            }

            $oldAvatar = $user->avatar;

            if ($avatar) {
                $data['avatar'] = $avatar->store('avatars', 'public');
            } elseif ($removeAvatar) {
                $data['avatar'] = null;
            }

            $user->update($data);

            if ($roles !== null) {
                $before = $user->roles->pluck('name')->sort()->values()->all();
                $user->syncRoles($roles);
                $user->load('roles');
                $after = $user->roles->pluck('name')->sort()->values()->all();

                $this->dropTrainerUnlessCustomer($user);

                if ($before !== $after) {
                    Audit::record('user.roles_changed', $user, "{$user->auditLabel()} roles: ".implode(', ', $before).' → '.implode(', ', $after), ['roles' => [$before, $after]]);
                }
            }

            if ($oldAvatar && array_key_exists('avatar', $data)) {
                Storage::disk('public')->delete($oldAvatar);
            }

            return $user;
        });
    }
}
