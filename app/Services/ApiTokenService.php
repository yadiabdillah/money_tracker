<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class ApiTokenService
{
    /**
     * List personal API tokens owned by the given user without exposing token hashes.
     */
    public function listUserTokens(User $user): Collection
    {
        return $user->apiTokens()
            ->orderByDesc('created_at')
            ->get(['id', 'user_id', 'name', 'last_used_at', 'expires_at', 'created_at']);
    }

    /**
     * Create a new personal API token and return both the persisted model and one-time plaintext token.
     *
     * @return array{token: ApiToken, plain_text_token: string}
     */
    public function createToken(User $user, string $name, ?Carbon $expiresAt = null): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $apiToken = ApiToken::create([
            'user_id' => $user->id,
            'name' => trim($name),
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $apiToken,
            'plain_text_token' => $plainToken,
        ];
    }

    /**
     * Revoke an API token after verifying user ownership.
     */
    public function revokeToken(User $user, ApiToken $apiToken): void
    {
        if ((int) $apiToken->user_id !== (int) $user->id) {
            abort(403, 'Unauthorized action.');
        }

        $apiToken->delete();
    }
}
