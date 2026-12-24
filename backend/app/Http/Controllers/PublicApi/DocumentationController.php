<?php

namespace App\Http\Controllers\PublicApi;

use App\Http\Controllers\Controller;
use App\Services\PublicApi\ApiReference;
use App\Services\PublicApi\OpenApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DocumentationController extends Controller
{
    public function show(): Response
    {
        return response()->view('public-api.docs', [
            'url' => config('public_api.url'), 'groups' => ApiReference::groups(), 'errors' => ApiReference::errors(),
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function openApi(): JsonResponse
    {
        return response()->json(OpenApi::document(), 200, ['Cache-Control' => 'public, max-age=300', 'Access-Control-Allow-Origin' => '*'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
