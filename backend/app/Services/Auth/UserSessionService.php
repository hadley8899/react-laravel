<?php

namespace App\Services\Auth;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Browser sign-ins are Sanctum tokens named SESSION_TOKEN. API keys share the table but are left alone here.
 */
class UserSessionService
{
    public const SESSION_TOKEN = 'auth-token';

    public function __construct(private ConnectorTokenService $connectors) {}

    /**
     * Ends every browser session except the one making the request, and disconnects AI assistants.
     */
    public function endOthers(User $user): void
    {
        $current = $user->currentAccessToken();

        $this->end($user, $current instanceof PersonalAccessToken ? $current->getKey() : null);
    }

    public function endAll(User $user): void
    {
        $this->end($user);
    }

    private function end(User $user, ?int $exceptTokenId = null): void
    {
        $user->tokens()
            ->where('name', self::SESSION_TOKEN)
            ->when($exceptTokenId !== null, fn ($query) => $query->whereKeyNot($exceptTokenId))
            ->delete();

        $this->connectors->revokeAll($user);
    }
}
