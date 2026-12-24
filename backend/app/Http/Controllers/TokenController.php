<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreApiKeyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A person's API keys for the public API. Sign-ins to the app share the table but can do anything ("*"), so
 * they are left out.
 */
class TokenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $keys = $request->user()->tokens()->latest('id')->get()
            ->reject(fn (PersonalAccessToken $key): bool => in_array('*', $key->abilities ?? [], true))
            ->map(fn (PersonalAccessToken $key): array => $this->details($key))->values();

        return response()->json(['data' => $keys, 'documentation_url' => config('public_api.url')]);
    }

    public function store(StoreApiKeyRequest $request): JsonResponse
    {
        $user = $request->user();
        $days = $request->validated('ttl_days');
        $created = $user->createToken($request->validated('name'), $request->validated('abilities'), $days ? now()->addDays((int) $days) : null);
        $created->accessToken->forceFill(['company_id' => $user->company_id])->save();

        // The key itself is only ever shown here.
        return response()->json(['token' => $created->plainTextToken, 'meta' => $this->details($created->accessToken)], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $key = PersonalAccessToken::query()->find($id);
        if (! $key) {
            return response()->json(['message' => 'Token not found'], 404);
        }
        $user = $request->user();
        if ($key->tokenable_type !== $user::class || (int) $key->tokenable_id !== (int) $user->getKey()) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }
        $key->delete();

        return response()->json(['message' => 'Token revoked']);
    }

    /**
     * @return array<string, mixed>
     */
    private function details(PersonalAccessToken $key): array
    {
        return $key->only(['id', 'name', 'abilities', 'last_used_at', 'created_at', 'expires_at']);
    }
}
