<?php

namespace App\Providers;

use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The body chart (muscle groups), read many times per page. Saving a group forgets it (see MuscleGroup).
        $this->app->singleton('gym.muscle-groups', fn () => \App\Models\MuscleGroup::loadCatalog());

        // One copy per app, so a value saved in one place is seen everywhere (it caches what it read).
        $this->app->singleton(\App\Services\GymSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One password rule for sign-up, admin-created users, password change and reset.
        // In production it also rejects passwords found in known data breaches (needs internet access).
        Password::defaults(fn () => Password::min(10)
            ->mixedCase()
            ->numbers()
            ->when($this->app->isProduction(), fn (Password $rule) => $rule->uncompromised()));

        // Who signed in, who tried and failed (never the password), who signed out.
        Event::listen(Login::class, fn (Login $e) => Audit::record('auth.login', $e->user, "{$e->user->email} signed in", userId: $e->user->getAuthIdentifier()));
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? Audit::record('auth.logout', $e->user, "{$e->user->email} signed out", userId: $e->user->getAuthIdentifier()) : null);
        Event::listen(Failed::class, fn (Failed $e) => Audit::record(
            'auth.login_failed',
            $e->user,
            'Failed sign-in for '.mb_substr((string) ($e->credentials['email'] ?? 'unknown'), 0, 120),
            userId: null,
        ));

        // Behind HTTPS (the normal case in production) make every generated link https too.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }
    }
}
