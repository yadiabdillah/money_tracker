<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    /**
     * Verify Telegram webhook requests against the configured secret token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedSecret = config('telegram.webhook_secret');
        $providedSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if (
            !is_string($expectedSecret) ||
            $expectedSecret === '' ||
            !is_string($providedSecret) ||
            $providedSecret === '' ||
            !hash_equals($expectedSecret, $providedSecret)
        ) {
            return $this->forbiddenResponse();
        }

        return $next($request);
    }

    /**
     * Build a standard 403 JSON error response.
     */
    private function forbiddenResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'FORBIDDEN',
                'message' => 'Invalid webhook secret token.',
            ],
        ], 403);
    }
}
