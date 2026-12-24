<?php

namespace App\Policies;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class TokenPolicy
{
    /**
     * Determine whether the user can create tokens.
     */
    public function create(User $user): bool
    {
        return $user->can('create_api_tokens');
    }

    /**
     * Determine whether the user can delete the token (owners only).
     */
    public function delete(User $user, PersonalAccessToken $token): bool
    {
        return $token->tokenable_type === $user::class && (int) $token->tokenable_id === (int) $user->getKey();
    }
}
