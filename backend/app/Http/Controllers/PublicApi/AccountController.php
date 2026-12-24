<?php

namespace App\Http\Controllers\PublicApi;

use App\Services\PublicApi\ApiShapes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends PublicApiController
{
    public function show(Request $request): JsonResponse
    {
        $key = $request->user()->currentAccessToken();

        return response()->json(['data' => [
            'business' => $this->company($request)->name,
            'key' => ['name' => $key->name, 'can' => $key->abilities, 'expires_at' => ApiShapes::date($key->expires_at)],
            'requests_per_minute' => config('public_api.requests_per_minute'),
        ]]);
    }
}
