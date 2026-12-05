<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthContextController extends Controller
{
    /**
     * Return the authenticated API user, family context, and Telegram link status.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('family');
        $telegramLinked = $user->telegram_id !== null;

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'telegram_linked' => $telegramLinked,
                    'telegram_username' => $user->telegram_username,
                    'telegram_linked_at' => $user->telegram_linked_at?->toIso8601String(),
                ],
                'family' => $user->family ? [
                    'id' => $user->family->id,
                    'name' => $user->family->name,
                ] : null,
                'telegram_linked' => $telegramLinked,
            ],
        ]);
    }
}
