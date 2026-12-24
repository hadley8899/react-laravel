<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole(User::ROLE_SUPER_ADMIN) ? true : null;
        });

        // Login checks the account status once; this keeps a deactivated person out afterwards. Only sign-ins may use
        // the app: an API key lists what it can do, instead of "*", and works on the public API alone.
        Sanctum::authenticateAccessTokensUsing(
            static fn ($token, bool $isValid): bool => $isValid && $token->tokenable?->status === 'active' && in_array('*', $token->abilities ?? [], true)
        );

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)
            ->by('login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('public', function (Request $request): array {
            $key = $request->bearerToken() ?: (string) $request->header('X-Api-Key');

            return [
                Limit::perMinute(config('public_api.requests_per_minute_per_ip'))->by('public-ip:'.$request->ip()),
                Limit::perMinute(config('public_api.requests_per_minute'))->by('public-key:'.($key !== '' ? hash('sha256', $key) : $request->ip())),
            ];
        });
    }
}
