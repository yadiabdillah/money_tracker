<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    /**
     * Authenticate incoming API requests using a hashed Bearer token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();
        if (!is_string($plainToken) || trim($plainToken) === '') {
            return $this->unauthorizedResponse('Missing or malformed Bearer token.');
        }

        $tokenHash = hash('sha256', trim($plainToken));

        $apiToken = ApiToken::with('user.family')
            ->where('token_hash', $tokenHash)
            ->first();

        if ($apiToken === null) {
            return $this->unauthorizedResponse('Invalid API token.');
        }

        if ($apiToken->expires_at !== null && $apiToken->expires_at->isPast()) {
            return $this->unauthorizedResponse('API token has expired.');
        }

        $user = $apiToken->user;
        if ($user === null || !$user->is_active || $user->family_id === null) {
            return $this->unauthorizedResponse('Token user account is inactive or unassigned.');
        }

        if ($apiToken->last_used_at === null || $apiToken->last_used_at->lt(now()->subSeconds(60))) {
            $apiToken->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }

    /**
     * Build a standard 401 JSON error response.
     */
    private function unauthorizedResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'UNAUTHENTICATED',
                'message' => $message,
            ],
        ], 401);
    }
}
