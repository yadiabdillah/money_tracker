<?php

use App\Http\Controllers\Api\TelegramWebhookController;
use App\Http\Controllers\Api\V1\AccountApiController;
use App\Http\Controllers\Api\V1\AuthContextController;
use App\Http\Controllers\Api\V1\CategoryApiController;
use App\Http\Controllers\Api\V1\SummaryApiController;
use App\Http\Controllers\Api\V1\TransactionApiController;
use Illuminate\Support\Facades\Route;

Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->middleware(['telegram.webhook', 'throttle:telegram-webhook'])
    ->name('api.telegram.webhook');

Route::prefix('v1')
    ->middleware(['auth.api_token', 'throttle:api'])
    ->group(function (): void {
        Route::get('/me', [AuthContextController::class, 'show'])->name('api.v1.me');

        Route::get('/accounts', [AccountApiController::class, 'index'])->name('api.v1.accounts.index');
        Route::post('/accounts/transfer', [AccountApiController::class, 'transfer'])->name('api.v1.accounts.transfer');

        Route::get('/categories', [CategoryApiController::class, 'index'])->name('api.v1.categories.index');

        Route::get('/transactions', [TransactionApiController::class, 'index'])->name('api.v1.transactions.index');
        Route::post('/transactions', [TransactionApiController::class, 'store'])->name('api.v1.transactions.store');
        Route::get('/transactions/{transaction}', [TransactionApiController::class, 'show'])->name('api.v1.transactions.show');
        Route::put('/transactions/{transaction}', [TransactionApiController::class, 'update'])->name('api.v1.transactions.update');
        Route::delete('/transactions/{transaction}', [TransactionApiController::class, 'destroy'])->name('api.v1.transactions.destroy');

        Route::get('/summary/monthly', [SummaryApiController::class, 'monthly'])->name('api.v1.summary.monthly');
    });
