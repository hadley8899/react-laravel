<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/**
 * AI assistants connected to an account, which are its live Passport tokens.
 */
class ConnectorTokenService
{
    /**
     * @return Collection<int, array{id: string, name: string, connected_at: string|null}>
     */
    public function connected(User $user): Collection
    {
        return $this->tokens($user)
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereIn('id', Passport::refreshToken()->newQuery()
                    ->select('access_token_id')
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())))
            ->with('client')
            ->latest('created_at')
            ->get()
            ->filter(fn (Token $token): bool => $token->client !== null)
            ->unique('client_id')
            ->map(fn (Token $token): array => [
                'id' => (string) $token->client_id,
                'name' => $token->client->name,
                'connected_at' => $token->created_at?->toIso8601String(),
            ])
            ->values();
    }

    public function revoke(User $user, string $clientId): int
    {
        return $this->revokeTokens($this->tokens($user)->where('client_id', $clientId));
    }

    public function revokeAll(User $user): int
    {
        return $this->revokeTokens($this->tokens($user));
    }

    /**
     * The refresh token has to go too, or the assistant just asks for a new access token.
     */
    private function revokeTokens(Builder $tokens): int
    {
        $ids = $tokens->pluck('id');
        Passport::refreshToken()->newQuery()->whereIn('access_token_id', $ids)->update(['revoked' => true]);

        return Passport::token()->newQuery()->whereIn('id', $ids)->update(['revoked' => true]);
    }

    private function tokens(User $user): Builder
    {
        return Passport::token()->newQuery()->where('user_id', $user->id);
    }
}
