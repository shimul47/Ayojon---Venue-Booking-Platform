<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Super admins can do everything.
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // One gate per moderator permission, e.g. Gate::allows('venues.moderate') or ->can('venues.moderate') on a route.
        foreach (array_keys(Permission::ALL) as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }
    }
}
