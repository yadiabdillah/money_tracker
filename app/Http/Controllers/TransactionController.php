<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    /**
     * Display paginated, filterable family transactions.
     */
    public function index(Request $request): View
    {
        $filters = [
            'start_date' => is_string($request->query('start_date')) ? trim($request->query('start_date')) : '',
            'end_date' => is_string($request->query('end_date')) ? trim($request->query('end_date')) : '',
            'type' => in_array($request->query('type'), ['income', 'expense', 'transfer'], true) ? $request->query('type') : '',
            'category_id' => is_numeric($request->query('category_id')) && (int) $request->query('category_id') > 0
                ? (int) $request->query('category_id')
                : '',
            'account_id' => is_numeric($request->query('account_id')) && (int) $request->query('account_id') > 0
                ? (int) $request->query('account_id')
                : '',
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $user = $request->user()->load('family');
        $transactions = $this->transactionService->getPaginatedTransactions($user, $filters);
        $summary = $this->transactionService->getFilteredSummary($user, $filters);
        $categories = $this->transactionService->getAccessibleCategories($user);
        $accounts = $this->transactionService->getAccessibleAccounts($user);

        return view('transactions.index', compact('user', 'transactions', 'summary', 'categories', 'accounts', 'filters'));
    }

    /**
     * Store a newly created transaction.
     */
    public function store(StoreTransactionRequest $request): RedirectResponse
    {
        $this->transactionService->createTransaction($request->user(), $request->validated());

        return redirect()
            ->route('transactions.index')
            ->with('success', 'Transaction added successfully.');
    }

    /**
     * Update an existing family transaction.
     */
    public function update(UpdateTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        $this->transactionService->updateTransaction($request->user(), $transaction, $request->validated());

        return redirect()
            ->back()
            ->with('success', 'Transaction updated successfully.');
    }

    /**
     * Soft-delete an existing family transaction.
     */
    public function destroy(Request $request, Transaction $transaction): RedirectResponse
    {
        $this->transactionService->deleteTransaction($request->user(), $transaction);

        return redirect()
            ->back()
            ->with('success', 'Transaction deleted successfully.');
    }
}
