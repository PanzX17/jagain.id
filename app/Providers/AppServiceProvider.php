<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // One Gate per permission in config/waf.php, e.g. @can('logs.clear') / ->can('logs.clear').
        foreach (config('waf.permissions', []) as $permission => $def) {
            Gate::define($permission, fn (User $user) => $user->status === 'active'
                && in_array($user->role, $def['roles'], true));
        }

        // Public API: limit per website (API client), not per IP — one website server forwards all its visitors.
        RateLimiter::for('waf-api', function (Request $request) {
            $client = $request->attributes->get('api_client');

            return Limit::perMinute(config('waf.api_rate_per_minute'))
                ->by($client ? 'client:' . $client->id : 'ip:' . $request->ip());
        });
    }
}
