<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Laravel\Passport\Passport;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        parent::register();

        // Assistants use the authorization code flow only.
        Passport::$deviceCodeGrantEnabled = false;
    }

    public function boot(): void
    {
        // The approval page shown when an AI assistant connects.
        Passport::authorizationView(fn (array $parameters) => response()
            ->view('mcp.authorize', $parameters)
            ->header('X-Frame-Options', 'DENY'));

        Passport::tokensExpireIn(now()->addDay());
        Passport::refreshTokensExpireIn(now()->addDays(30));
    }
}
