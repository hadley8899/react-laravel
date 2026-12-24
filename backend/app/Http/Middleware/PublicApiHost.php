<?php

namespace App\Http\Middleware;

use App\Services\PublicApi\ApiErrors;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Keeps the public API's address to the public API: none of the app's own routes answer there. Also gives each
 * request an ID, so a customer's developer can tell us which one went wrong.
 */
class PublicApiHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::matches($request)) {
            return $next($request);
        }

        $id = 'req_'.Str::lower((string) Str::ulid());
        $request->attributes->set('public_api_request_id', $id);
        if ($request->is('/', 'docs', 'openapi.json')) {
            return $next($request);
        }

        $request->headers->set('Accept', 'application/json');
        $response = $request->is('v1/*') ? $next($request) : ApiErrors::render(new NotFoundHttpException, $request);
        $response->headers->set('X-Request-Id', $id);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public static function matches(Request $request): bool
    {
        return $request->getHost() === config('public_api.host');
    }
}
