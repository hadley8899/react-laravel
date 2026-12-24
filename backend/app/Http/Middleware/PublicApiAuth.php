<?php

namespace App\Http\Middleware;

use App\Services\Auth\AccountAccess;
use App\Services\PublicApi\ApiException;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an API key in, checking on every request that it still works, that its owner's account does, and that
 * both may do what the route needs (for example `public_api:customers:write`).
 */
class PublicApiAuth
{
    public function __construct(private readonly AccountAccess $access) {}

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $plainKey = $request->bearerToken() ?: trim((string) $request->header('X-Api-Key'));
        if ($plainKey === '') {
            throw new ApiException('missing_key', 'Send your API key in the Authorization header: "Bearer YOUR_KEY".', 401);
        }

        $key = PersonalAccessToken::findToken($plainKey);
        // A sign-in to the app can do anything ("*"). It is not an API key.
        if (! $key || in_array('*', $key->abilities ?? [], true) || ! $key->tokenable) {
            throw new ApiException('invalid_key', 'This API key is wrong or has been deleted.', 401);
        }
        if ($key->expires_at?->isPast()) {
            throw new ApiException('expired_key', 'This API key has expired. Create a new one.', 401);
        }

        $user = $key->tokenable;
        if ($this->access->denial($user) !== null) {
            throw new ApiException('account_not_active', 'The account behind this key is not active, or its free trial has ended.', 403);
        }
        if ((int) $key->company_id !== (int) $user->company_id) {
            throw new ApiException('key_owner_moved', 'The person who made this key no longer belongs to that business. Create a new key.', 403);
        }
        if ($ability !== null) {
            $this->ensureCan($key, $ability);
        }

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }
        $request->setUserResolver(static fn () => $user->withAccessToken($key));

        return $next($request);
    }

    private function ensureCan(PersonalAccessToken $key, string $ability): void
    {
        if (! $key->can($ability)) {
            throw new ApiException('key_not_allowed', "This key does not have \"{$ability}\". Create a key that does.", 403);
        }
        foreach (config("public_api.abilities.{$ability}") as $permission) {
            if (! $key->tokenable->can($permission)) {
                throw new ApiException('owner_not_allowed', 'The person who made this key is not allowed to do this.', 403);
            }
        }
    }
}
