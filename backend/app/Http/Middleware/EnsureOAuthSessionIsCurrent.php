<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A browser left signed in on the approval page must not outlive a password or two-factor change,
 * or an account being suspended.
 */
class EnsureOAuthSessionIsCurrent
{
    public const KEY = 'oauth_account_stamp';

    public function __construct(private AccountAccess $access) {}

    public static function stamp(User $user): string
    {
        return hash('sha256', $user->password.'|'.$user->two_factor_confirmed_at);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->is('oauth/authorize') ? Auth::guard('web')->user()?->fresh() : null;

        if ($user !== null && ($request->session()->get(self::KEY) !== self::stamp($user) || $this->access->denial($user) !== null)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->guest(route('login'));
        }

        return $next($request);
    }
}
