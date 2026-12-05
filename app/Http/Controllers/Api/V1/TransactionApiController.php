<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreApiTransactionRequest;
use App\Http\Requests\Api\UpdateApiTransactionRequest;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionApiController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    /**
     * List paginated family transactions with optional filters and aggregate summary.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = [
            'start_date' => is_string($request->query('start_date')) ? trim($request->query('start_date')) : '',
            'end_date' => is_string($request->query('end_date')) ? trim($request->query('end_date')) : '',
            'type' => in_array($request->query('type'), ['income', 'expense', 'transfer'], true)
                ? $request->query('type')
                : '',
            'category_id' => is_numeric($request->query('category_id')) && (int) $request->query('category_id') > 0
                ? (int) $request->query('category_id')
                : '',
            'account_id' => is_numeric($request->query('account_id')) && (int) $request->query('account_id') > 0
                ? (int) $request->query('account_id')
                : '',
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $perPageRaw = $request->query('per_page', 20);
        $perPage = is_numeric($perPageRaw) ? max(1, min(100, (int) $perPageRaw)) : 20;

        $user = $request->user();
        $paginator = $this->transactionService->getPaginatedTransactions($user, $filters, $perPage);
        $summary = $this->transactionService->getFilteredSummary($user, $filters);

        $items = $paginator->getCollection()
            ->map(fn (Transaction $transaction): array => self::formatTransaction($transaction))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'pagination' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
                'summary' => $summary,
            ],
        ]);
    }

    /**
     * Create a new family income or expense transaction.
     */
    public function store(StoreApiTransactionRequest $request): JsonResponse
    {
        $transaction = $this->transactionService->createTransaction($request->user(), $request->validated());
        $transaction->load(['category', 'user', 'account', 'transferAccount']);

        return response()->json([
            'success' => true,
            'data' => self::formatTransaction($transaction),
        ], 201);
    }

    /**
     * Show a single non-deleted family transaction.
     */
    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        if ((int) $transaction->family_id !== (int) $request->user()->family_id) {
            abort(403, 'Unauthorized action.');
        }

        if ($transaction->is_deleted) {
            abort(404);
        }

        $transaction->load(['category', 'user', 'account', 'transferAccount']);

        return response()->json([
            'success' => true,
            'data' => self::formatTransaction($transaction),
        ]);
    }

    /**
     * Update an existing family transaction.
     */
    public function update(UpdateApiTransactionRequest $request, Transaction $transaction): JsonResponse
    {
        $updated = $this->transactionService->updateTransaction($request->user(), $transaction, $request->validated());
        $updated->load(['category', 'user', 'account', 'transferAccount']);

        return response()->json([
            'success' => true,
            'data' => self::formatTransaction($updated),
        ]);
    }

    /**
     * Soft-delete an existing family transaction.
     */
    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        $this->transactionService->deleteTransaction($request->user(), $transaction);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $transaction->id,
                'deleted' => true,
            ],
        ]);
    }

    /**
     * Normalize a Transaction model into the public API response shape.
     *
     * @return array<string, mixed>
     */
    public static function formatTransaction(Transaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'type' => $transaction->type,
            'amount' => (float) $transaction->amount,
            'description' => $transaction->description,
            'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
            'account' => $transaction->account ? [
                'id' => $transaction->account->id,
                'name' => $transaction->account->name,
                'account_type' => $transaction->account->account_type,
            ] : null,
            'transfer_account' => $transaction->transferAccount ? [
                'id' => $transaction->transferAccount->id,
                'name' => $transaction->transferAccount->name,
                'account_type' => $transaction->transferAccount->account_type,
            ] : null,
            'category' => $transaction->category ? [
                'id' => $transaction->category->id,
                'name' => $transaction->category->name,
                'type' => $transaction->category->type,
            ] : null,
            'recorded_by' => $transaction->user ? [
                'id' => $transaction->user->id,
                'name' => $transaction->user->name,
            ] : null,
            'created_at' => $transaction->created_at?->toIso8601String(),
            'updated_at' => $transaction->updated_at?->toIso8601String(),
        ];
    }
}
