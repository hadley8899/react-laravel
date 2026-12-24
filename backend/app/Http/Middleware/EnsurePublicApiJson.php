<?php

namespace App\Http\Middleware;

use App\Services\PublicApi\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses anything that is not JSON, which would otherwise look like an empty request. */
class EnsurePublicApiJson
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST')) {
            if (! $request->isJson()) {
                throw new ApiException('json_required', 'Send JSON, with the header "Content-Type: application/json".', 415);
            }
            if (! is_array(json_decode($request->getContent(), true))) {
                throw new ApiException('invalid_json', 'The request body is not valid JSON.', 400);
            }
        }

        return $next($request);
    }
}
