<?php

namespace App\Http\Controllers;

use App\Services\Auth\ConnectorTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConnectedAssistantController extends Controller
{
    public function __construct(private ConnectorTokenService $connectors) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->connectors->connected($request->user())]);
    }

    public function destroy(Request $request, string $client): JsonResponse
    {
        abort_unless($this->connectors->revoke($request->user(), $client) > 0, 404, 'That assistant is not connected.');

        return response()->json(['message' => 'Assistant disconnected']);
    }
}
