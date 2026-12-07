<?php

namespace App\Providers;

use App\Models\Exercise;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\PromoCode;
use App\Models\User;
use App\Policies\ExercisePolicy;
use App\Policies\MembershipPlanPolicy;
use App\Policies\MembershipPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PromoCodePolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
        Permission::class => PermissionPolicy::class,
        Exercise::class => ExercisePolicy::class,
        MembershipPlan::class => MembershipPlanPolicy::class,
        Membership::class => MembershipPolicy::class,
        PromoCode::class => PromoCodePolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Super admins pass every *permission* check ("users.edit", ...).
        // Policy abilities ("update", "delete") have no dot and are deliberately
        // NOT bypassed, so rules like "cannot delete yourself" apply to everyone.
        Gate::before(function (User $user, string $ability) {
            return str_contains($ability, '.') && $user->isSuperAdmin() ? true : null;
        });
    }
}
