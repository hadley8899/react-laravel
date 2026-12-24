<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A connector token lasts for weeks, so the sign-in rules are checked again on every request.
 */
class EnsureConnectorAccountAllowed
{
    public function __construct(private AccountAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = User::query()->with('company')->findOrFail($request->user()->getAuthIdentifier());
        $denial = $this->access->denial($user);

        if ($denial !== null) {
            return response()->json(['message' => $denial[1]], 403);
        }

        return $next($request);
    }
}
