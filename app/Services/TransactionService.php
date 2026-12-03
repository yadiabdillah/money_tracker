<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TransactionService
{
    /**
     * Retrieve paginated family transactions matching optional filters.
     */
    public function getPaginatedTransactions(User $user, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        if (!$user->family_id) {
            return new LengthAwarePaginator([], 0, $perPage);
        }

        $query = Transaction::with(['category', 'user', 'account', 'transferAccount'])
            ->forFamily((int) $user->family_id)
            ->notDeleted();

        $this->applyFilters($query, $filters);

        return $query
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Compute aggregate income, expense, net balance, and count for filtered transactions.
     *
     * @return array{total_income: float, total_expense: float, net_balance: float, total_count: int}
     */
    public function getFilteredSummary(User $user, array $filters): array
    {
        if (!$user->family_id) {
            return [
                'total_income' => 0.0,
                'total_expense' => 0.0,
                'net_balance' => 0.0,
                'total_count' => 0,
            ];
        }

        $query = Transaction::query()
            ->forFamily((int) $user->family_id)
            ->notDeleted();

        $this->applyFilters($query, $filters);

        $stats = $query->selectRaw("
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense,
            COUNT(*) AS total_count
        ")->first();

        $totalIncome = (float) ($stats->total_income ?? 0);
        $totalExpense = (float) ($stats->total_expense ?? 0);

        return [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_balance' => $totalIncome - $totalExpense,
            'total_count' => (int) ($stats->total_count ?? 0),
        ];
    }

    /**
     * Retrieve active global and family-specific categories ordered by type and name.
     */
    public function getAccessibleCategories(User $user): Collection
    {
        return Category::forFamily($user->family_id)
            ->active()
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'family_id', 'name', 'type']);
    }

    /**
     * Retrieve active accounts belonging to the authenticated user's family.
     */
    public function getAccessibleAccounts(User $user): Collection
    {
        if (!$user->family_id) {
            return new Collection();
        }

        return Account::forFamily((int) $user->family_id)
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'family_id', 'name', 'account_type', 'is_default']);
    }

    /**
     * Create a new transaction scoped to the authenticated user's family.
     */
    public function createTransaction(User $user, array $data): Transaction
    {
        abort_unless($user->family_id !== null, 403);

        return Transaction::create([
            'family_id' => (int) $user->family_id,
            'user_id' => (int) $user->id,
            'account_id' => (int) $data['account_id'],
            'transfer_account_id' => null,
            'type' => $data['type'],
            'category_id' => (int) $data['category_id'],
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
            'transaction_date' => $data['transaction_date'],
            'is_deleted' => false,
        ]);
    }

    /**
     * Update an existing transaction after verifying family ownership and active state.
     */
    public function updateTransaction(User $user, Transaction $transaction, array $data): Transaction
    {
        $this->ensureTransactionAccessible($user, $transaction);

        if ($transaction->type === 'transfer') {
            abort(422, 'Transfers cannot be edited directly. Delete the transfer and create a new one.');
        }

        $transaction->fill([
            'account_id' => (int) $data['account_id'],
            'type' => $data['type'],
            'category_id' => (int) $data['category_id'],
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
            'transaction_date' => $data['transaction_date'],
        ]);
        $transaction->save();

        return $transaction;
    }

    /**
     * Soft-delete a transaction while maintaining both is_deleted and deleted_at flags.
     */
    public function deleteTransaction(User $user, Transaction $transaction): void
    {
        $this->ensureTransactionAccessible($user, $transaction);

        DB::transaction(function () use ($transaction): void {
            $transaction->is_deleted = true;
            $transaction->save();
            $transaction->delete();
        });
    }

    /**
     * Enforce family isolation and non-deleted invariants before mutating a transaction.
     */
    private function ensureTransactionAccessible(User $user, Transaction $transaction): void
    {
        if ((int) $transaction->family_id !== (int) $user->family_id) {
            abort(403, 'Unauthorized action.');
        }

        if ($transaction->is_deleted) {
            abort(404);
        }
    }

    /**
     * Apply sanitized filter criteria onto a transaction query builder.
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $startDate = $filters['start_date'] ?? null;
        if ($this->isValidDate($startDate)) {
            $query->where('transaction_date', '>=', $startDate);
        }

        $endDate = $filters['end_date'] ?? null;
        if ($this->isValidDate($endDate)) {
            $query->where('transaction_date', '<=', $endDate);
        }

        $type = $filters['type'] ?? null;
        if (in_array($type, ['income', 'expense', 'transfer'], true)) {
            $query->where('type', $type);
        }

        $categoryId = $filters['category_id'] ?? null;
        if (is_numeric($categoryId) && (int) $categoryId > 0) {
            $query->where('category_id', (int) $categoryId);
        }

        $accountId = $filters['account_id'] ?? null;
        if (is_numeric($accountId) && (int) $accountId > 0) {
            $targetAccountId = (int) $accountId;
            $query->where(function (Builder $q) use ($targetAccountId): void {
                $q->where('account_id', $targetAccountId)
                    ->orWhere('transfer_account_id', $targetAccountId);
            });
        }

        $search = isset($filters['search']) && is_string($filters['search'])
            ? trim($filters['search'])
            : '';

        if ($search !== '') {
            $term = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('description', 'like', $term)
                    ->orWhereHas('category', fn (Builder $cq) => $cq->where('name', 'like', $term))
                    ->orWhereHas('account', fn (Builder $aq) => $aq->where('name', 'like', $term))
                    ->orWhereHas('transferAccount', fn (Builder $tq) => $tq->where('name', 'like', $term));
            });
        }
    }

    /**
     * Verify a value is a strict Y-m-d calendar date string.
     */
    private function isValidDate(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }
}
