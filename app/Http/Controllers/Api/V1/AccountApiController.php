<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreApiTransferRequest;
use App\Models\Account;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountApiController extends Controller
{
    public function __construct(
        protected AccountService $accountService
    ) {}

    /**
     * List family accounts with computed live balances and summary KPIs.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = [
            'account_type' => in_array($request->query('account_type'), ['bank', 'ewallet', 'cash'], true)
                ? $request->query('account_type')
                : null,
            'status' => in_array($request->query('status'), ['active', 'inactive'], true)
                ? $request->query('status')
                : null,
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $data = $this->accountService->getFamilyAccountsData($request->user(), $filters);

        $accounts = $data['accounts']->map(fn (Account $account): array => [
            'id' => $account->id,
            'name' => $account->name,
            'account_type' => $account->account_type,
            'account_number' => $account->account_number,
            'initial_balance' => (float) $account->initial_balance,
            'live_balance' => (float) $account->live_balance,
            'transactions_count' => (int) $account->transactions_count,
            'is_default' => (bool) $account->is_default,
            'is_active' => (bool) $account->is_active,
        ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'accounts' => $accounts,
                'summary' => $data['summary'],
            ],
        ]);
    }

    /**
     * Record an account-to-account transfer within the authenticated user's family.
     */
    public function transfer(StoreApiTransferRequest $request): JsonResponse
    {
        $transaction = $this->accountService->createTransfer($request->user(), $request->validated());
        $transaction->load(['category', 'user', 'account', 'transferAccount']);

        return response()->json([
            'success' => true,
            'data' => TransactionApiController::formatTransaction($transaction),
        ], 201);
    }
}
