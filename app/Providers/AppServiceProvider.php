<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super admin bypasses every gate; return null to let others fall through.
        // task types and labels: super admin only (everyone else just assigns the existing ones)
        $this->app->scoped('settings.cache', fn () => new \ArrayObject);
        Gate::define('manage-system', fn ($user) => $user->hasRole('super_admin'));
        // granted per role on the Team page
        foreach (array_keys(\App\Livewire\Team\Index::PERMISSIONS) as $p) {
            Gate::define($p, fn ($user) => $user->checkPermissionTo($p));
        }
        Gate::before(fn ($user, $ability) => $user->hasRole('super_admin') ? true : null);
    }
}
