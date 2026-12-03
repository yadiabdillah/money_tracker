<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AccountService
{
    /**
     * Retrieve family accounts with live balances, transaction counts, and summary KPIs.
     *
     * @param  array{account_type?: string, status?: string, search?: string}  $filters
     * @return array{accounts: Collection, summary: array{total_accounts: int, active_accounts: int, total_balance: float, default_account_name: string}}
     */
    public function getFamilyAccountsData(User $user, array $filters = []): array
    {
        if (!$user->family_id) {
            return [
                'accounts' => new Collection(),
                'summary' => [
                    'total_accounts' => 0,
                    'active_accounts' => 0,
                    'total_balance' => 0.0,
                    'default_account_name' => '—',
                ],
            ];
        }

        $familyId = (int) $user->family_id;
        $allAccounts = $this->getAccountsWithLiveBalances($familyId);

        $defaultAccount = $allAccounts->firstWhere('is_default', true);
        $summary = [
            'total_accounts' => $allAccounts->count(),
            'active_accounts' => $allAccounts->where('is_active', true)->count(),
            'total_balance' => (float) round($allAccounts->sum(fn (Account $account): float => (float) $account->live_balance), 2),
            'default_account_name' => $defaultAccount ? $defaultAccount->name : '—',
        ];

        $filteredAccounts = $this->filterAccountCollection($allAccounts, $filters);

        return [
            'accounts' => $filteredAccounts,
            'summary' => $summary,
        ];
    }

    /**
     * Retrieve family accounts enriched with computed live_balance and transactions_count (no N+1).
     */
    public function getAccountsWithLiveBalances(int $familyId, bool $activeOnly = false): Collection
    {
        $accounts = Account::forFamily($familyId)
            ->when($activeOnly, fn (Builder $q) => $q->active())
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        if ($accounts->isEmpty()) {
            return $accounts;
        }

        $primaryAggregates = DB::table('transactions')
            ->where('family_id', $familyId)
            ->whereNull('deleted_at')
            ->where('is_deleted', false)
            ->groupBy('account_id')
            ->selectRaw("
                account_id,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense,
                COALESCE(SUM(CASE WHEN type = 'transfer' THEN amount ELSE 0 END), 0) AS transfers_out,
                COUNT(*) AS tx_count
            ")
            ->get()
            ->keyBy('account_id');

        $incomingTransferAggregates = DB::table('transactions')
            ->where('family_id', $familyId)
            ->whereNull('deleted_at')
            ->where('is_deleted', false)
            ->where('type', 'transfer')
            ->whereNotNull('transfer_account_id')
            ->groupBy('transfer_account_id')
            ->selectRaw("
                transfer_account_id,
                COALESCE(SUM(amount), 0) AS transfers_in,
                COUNT(*) AS transfer_in_count
            ")
            ->get()
            ->keyBy('transfer_account_id');

        foreach ($accounts as $account) {
            $primary = $primaryAggregates->get($account->id);
            $incoming = $incomingTransferAggregates->get($account->id);

            $income = $primary ? (float) $primary->total_income : 0.0;
            $expense = $primary ? (float) $primary->total_expense : 0.0;
            $transfersOut = $primary ? (float) $primary->transfers_out : 0.0;
            $transfersIn = $incoming ? (float) $incoming->transfers_in : 0.0;

            $liveBalance = (float) $account->initial_balance + $income - $expense + $transfersIn - $transfersOut;
            $txCount = ($primary ? (int) $primary->tx_count : 0) + ($incoming ? (int) $incoming->transfer_in_count : 0);

            $account->setAttribute('live_balance', round($liveBalance, 2));
            $account->setAttribute('transactions_count', $txCount);
        }

        return $accounts;
    }

    /**
     * Create a new financial account scoped to the user's family.
     */
    public function createAccount(User $user, array $data): Account
    {
        abort_unless($user->family_id !== null, 403);

        return DB::transaction(function () use ($user, $data): Account {
            $familyId = (int) $user->family_id;
            $hasDefault = Account::forFamily($familyId)->default()->exists();
            $isDefault = !$hasDefault || (bool) ($data['is_default'] ?? false);

            if ($isDefault) {
                Account::forFamily($familyId)->update(['is_default' => false]);
            }

            $isActive = $isDefault ? true : (bool) ($data['is_active'] ?? true);
            $accountNumber = isset($data['account_number']) && is_string($data['account_number'])
                ? trim($data['account_number'])
                : '';

            return Account::create([
                'family_id' => $familyId,
                'name' => trim((string) $data['name']),
                'account_type' => $data['account_type'],
                'account_number' => $accountNumber !== '' ? $accountNumber : null,
                'initial_balance' => $data['initial_balance'],
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);
        });
    }

    /**
     * Update an existing family account.
     */
    public function updateAccount(User $user, Account $account, array $data): Account
    {
        $this->ensureAccountAccessible($user, $account);

        return DB::transaction(function () use ($account, $data): Account {
            $familyId = (int) $account->family_id;
            $wantsDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : $account->is_default;

            // Prevent leaving a family without any default account.
            $isDefault = $account->is_default ? true : $wantsDefault;

            if ($isDefault && !$account->is_default) {
                Account::forFamily($familyId)
                    ->where('id', '!=', $account->id)
                    ->update(['is_default' => false]);
            }

            $isActive = $isDefault
                ? true
                : (array_key_exists('is_active', $data)
                    ? (bool) ($data['is_active'] ?? $account->is_active)
                    : $account->is_active);

            $accountNumber = isset($data['account_number']) && is_string($data['account_number'])
                ? trim($data['account_number'])
                : '';

            $account->fill([
                'name' => trim((string) $data['name']),
                'account_type' => $data['account_type'],
                'account_number' => $accountNumber !== '' ? $accountNumber : null,
                'initial_balance' => $data['initial_balance'],
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);
            $account->save();

            return $account;
        });
    }

    /**
     * Toggle active/inactive status of an account, protecting the default account.
     *
     * @return array{toggled: bool, account: Account, message: string}
     */
    public function toggleAccountStatus(User $user, Account $account): array
    {
        $this->ensureAccountAccessible($user, $account);

        if ($account->is_default && $account->is_active) {
            return [
                'toggled' => false,
                'account' => $account,
                'message' => 'Default account cannot be deactivated. Set another account as default first.',
            ];
        }

        $account->is_active = !$account->is_active;
        $account->save();

        return [
            'toggled' => true,
            'account' => $account,
            'message' => $account->is_active ? 'Account activated.' : 'Account deactivated.',
        ];
    }

    /**
     * Delete a non-default account if it has no referencing transactions (including soft-deleted).
     *
     * @return array{deleted: bool, message: string}
     */
    public function deleteAccount(User $user, Account $account): array
    {
        $this->ensureAccountAccessible($user, $account);

        if ($account->is_default) {
            return [
                'deleted' => false,
                'message' => 'Default account cannot be deleted. Set another account as default first.',
            ];
        }

        $hasTransactions = Transaction::withTrashed()
            ->where(function (Builder $q) use ($account): void {
                $q->where('account_id', $account->id)
                    ->orWhere('transfer_account_id', $account->id);
            })
            ->exists();

        if ($hasTransactions) {
            return [
                'deleted' => false,
                'message' => 'Account cannot be deleted because it has existing transactions. You can deactivate it instead.',
            ];
        }

        $account->delete();

        return [
            'deleted' => true,
            'message' => 'Account deleted successfully.',
        ];
    }

    /**
     * Create an account-to-account transfer transaction within the same family.
     */
    public function createTransfer(User $user, array $data): Transaction
    {
        abort_unless($user->family_id !== null, 403);

        return DB::transaction(function () use ($user, $data): Transaction {
            $familyId = (int) $user->family_id;
            $fromAccountId = (int) $data['from_account_id'];
            $toAccountId = (int) $data['to_account_id'];

            if ($fromAccountId === $toAccountId) {
                abort(422, 'Source and destination accounts must be different.');
            }

            $fromAccount = Account::forFamily($familyId)->active()->find($fromAccountId);
            $toAccount = Account::forFamily($familyId)->active()->find($toAccountId);

            if (!$fromAccount || !$toAccount) {
                abort(403, 'Both accounts must be active and belong to your family.');
            }

            $description = isset($data['description']) && is_string($data['description'])
                ? trim($data['description'])
                : '';

            return Transaction::create([
                'family_id' => $familyId,
                'user_id' => (int) $user->id,
                'account_id' => $fromAccount->id,
                'transfer_account_id' => $toAccount->id,
                'category_id' => null,
                'type' => 'transfer',
                'amount' => $data['amount'],
                'description' => $description !== '' ? $description : null,
                'transaction_date' => $data['transaction_date'],
                'is_deleted' => false,
            ]);
        });
    }

    /**
     * Ensure a family has a default active account, creating "Main Bank Account" if none exists.
     */
    public function ensureDefaultAccountForFamily(int $familyId): Account
    {
        $default = Account::forFamily($familyId)->default()->first();
        if ($default) {
            return $default;
        }

        $existing = Account::forFamily($familyId)->orderBy('id')->first();
        if ($existing) {
            $existing->is_default = true;
            $existing->is_active = true;
            $existing->save();

            return $existing;
        }

        return Account::create([
            'family_id' => $familyId,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'account_number' => null,
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    /**
     * Enforce family isolation before mutating an account.
     */
    private function ensureAccountAccessible(User $user, Account $account): void
    {
        if ((int) $account->family_id !== (int) $user->family_id) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Filter the enriched accounts collection by account_type, status, and search term.
     *
     * @param  array{account_type?: string, status?: string, search?: string}  $filters
     */
    private function filterAccountCollection(Collection $accounts, array $filters): Collection
    {
        $accountType = $filters['account_type'] ?? null;
        $status = $filters['status'] ?? null;
        $search = isset($filters['search']) && is_string($filters['search'])
            ? mb_strtolower(trim($filters['search']))
            : '';

        return $accounts->filter(function (Account $account) use ($accountType, $status, $search): bool {
            if (in_array($accountType, ['bank', 'ewallet', 'cash'], true) && $account->account_type !== $accountType) {
                return false;
            }

            if ($status === 'active' && !$account->is_active) {
                return false;
            }

            if ($status === 'inactive' && $account->is_active) {
                return false;
            }

            if ($search !== '') {
                $nameMatch = str_contains(mb_strtolower($account->name), $search);
                $numberMatch = $account->account_number !== null
                    && str_contains(mb_strtolower($account->account_number), $search);

                if (!$nameMatch && !$numberMatch) {
                    return false;
                }
            }

            return true;
        })->values();
    }
}
