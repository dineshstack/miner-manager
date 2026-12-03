<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(12);

            // The breached-password check calls the HaveIBeenPwned API, so it is production-only.
            return $this->app->isProduction()
                ? $rule->mixedCase()->numbers()->uncompromised()
                : $rule;
        });

        // Changing a pool URL redirects real money: 5 per minute per user, 20 per minute per IP.
        RateLimiter::for('pool-updates', function (Request $request) {
            return [
                Limit::perMinute(5)->by('user:'.$request->user()?->getAuthIdentifier()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('miner-writes', function (Request $request) {
            return Limit::perMinute(20)->by('user:'.$request->user()?->getAuthIdentifier());
        });

        RateLimiter::for('avatar-uploads', function (Request $request) {
            return Limit::perMinute(10)->by('user:'.$request->user()?->getAuthIdentifier());
        });
    }
}
