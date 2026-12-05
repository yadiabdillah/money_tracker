<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __construct(
        protected TelegramBotService $telegramBotService
    ) {}

    /**
     * Receive and dispatch incoming Telegram Bot webhook updates.
     */
    public function handle(Request $request): JsonResponse
    {
        $result = $this->telegramBotService->handleWebhookUpdate($request->all());

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
