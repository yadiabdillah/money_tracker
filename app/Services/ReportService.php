<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Palette for expense and income category breakdown items.
     */
    private const CATEGORY_COLORS = [
        '#3b82f6',
        '#10b981',
        '#f59e0b',
        '#ef4444',
        '#8b5cf6',
        '#06b6d4',
        '#ec4899',
        '#84cc16',
    ];

    /**
     * Maximum inclusive day span for daily trend granularity.
     */
    private const DAILY_SPAN_LIMIT = 45;

    /**
     * Normalize and validate report filter inputs.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}
     */
    public function normalizeFilters(array $rawFilters): array
    {
        $now = Carbon::now();
        $defaultStart = $now->copy()->startOfMonth()->toDateString();
        $defaultEnd = $now->copy()->endOfMonth()->toDateString();

        $startDate = $this->isValidDate($rawFilters['start_date'] ?? null)
            ? (string) $rawFilters['start_date']
            : $defaultStart;

        $endDate = $this->isValidDate($rawFilters['end_date'] ?? null)
            ? (string) $rawFilters['end_date']
            : $defaultEnd;

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $accountId = $this->normalizePositiveInt($rawFilters['account_id'] ?? null);
        $categoryId = $this->normalizePositiveInt($rawFilters['category_id'] ?? null);

        $rawType = $rawFilters['type'] ?? 'all';
        $type = in_array($rawType, ['all', 'income', 'expense', 'transfer'], true)
            ? $rawType
            : 'all';

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'account_id' => $accountId,
            'type' => $type,
            'category_id' => $categoryId,
        ];
    }

    /**
     * Aggregate family-scoped KPIs, trends, breakdowns, account flows, and paginated ledger.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array<string, mixed>
     */
    public function getReportData(User $user, array $filters): array
    {
        if ($user->family_id === null) {
            return $this->emptyReportData($filters);
        }

        $familyId = (int) $user->family_id;

        $kpis = $this->buildKpis($familyId, $filters);
        $trend = $this->buildTrend($familyId, $filters);
        $categoryBreakdown = $this->buildCategoryBreakdown(
            $familyId,
            $filters,
            $kpis['total_income'],
            $kpis['total_expense']
        );
        $accountFlows = $this->buildAccountFlows($familyId, $filters);
        $transactions = $this->buildPaginatedTransactions($familyId, $filters);

        return [
            'filters' => $filters,
            'kpis' => $kpis,
            'trend' => $trend,
            'category_breakdown' => $categoryBreakdown,
            'account_flows' => $accountFlows,
            'transactions' => $transactions,
        ];
    }

    /**
     * Stream filtered family transactions as UTF-8 CSV with BOM and formula-injection protection.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @param  resource  $handle
     */
    public function writeCsvToStream(User $user, array $filters, $handle): void
    {
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Date',
            'Type',
            'Category',
            'Account',
            'Transfer To',
            'Description',
            'Amount',
            'Recorded By',
        ]);

        if ($user->family_id === null) {
            return;
        }

        $query = Transaction::with(['category', 'user', 'account', 'transferAccount'])
            ->forFamily((int) $user->family_id)
            ->notDeleted();

        $this->applyCommonFilters($query, $filters);

        $cursor = $query
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->cursor();

        foreach ($cursor as $tx) {
            $date = $tx->transaction_date ? $tx->transaction_date->format('Y-m-d') : '';
            $typeLabel = ucfirst((string) $tx->type);
            $categoryName = $tx->type === 'transfer'
                ? 'Transfer'
                : ($tx->category?->name ?? 'Uncategorized');
            $accountName = $tx->account?->name ?? 'Unknown';
            $transferToName = $tx->transferAccount?->name ?? '';
            $description = $tx->description ?? '';
            $amount = number_format((float) $tx->amount, 2, '.', '');
            $recordedBy = $tx->user?->name ?? 'Unknown';

            fputcsv($handle, [
                $this->sanitizeCsvCell($date),
                $this->sanitizeCsvCell($typeLabel),
                $this->sanitizeCsvCell($categoryName),
                $this->sanitizeCsvCell($accountName),
                $this->sanitizeCsvCell($transferToName),
                $this->sanitizeCsvCell($description),
                $amount,
                $this->sanitizeCsvCell($recordedBy),
            ]);
        }
    }

    /**
     * Neutralize spreadsheet formula triggers in CSV string cells.
     */
    public function sanitizeCsvCell(?string $value): string
    {
        $cell = (string) ($value ?? '');
        if ($cell === '') {
            return '';
        }

        $trimmed = ltrim($cell);
        $triggers = ['=', '+', '-', '@', "\t", "\r"];

        if (
            in_array($cell[0], $triggers, true)
            || ($trimmed !== '' && in_array($trimmed[0], $triggers, true))
        ) {
            return "'" . $cell;
        }

        return $cell;
    }

    /**
     * Build zeroed report structure when the user has no assigned family.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array<string, mixed>
     */
    private function emptyReportData(array $filters): array
    {
        $buckets = $this->generateTrendBuckets($filters['start_date'], $filters['end_date']);
        $zeroSeries = array_fill(0, count($buckets['labels']), 0.0);

        return [
            'filters' => $filters,
            'kpis' => [
                'total_income' => 0.0,
                'total_expense' => 0.0,
                'net_savings' => 0.0,
                'savings_rate' => 0.0,
                'transaction_count' => 0,
                'transfer_volume' => 0.0,
            ],
            'trend' => [
                'granularity' => $buckets['granularity'],
                'labels' => $buckets['labels'],
                'incomes' => $zeroSeries,
                'expenses' => $zeroSeries,
                'has_data' => false,
            ],
            'category_breakdown' => [
                'expense_items' => [],
                'income_items' => [],
                'all_items' => [],
                'has_expense_data' => false,
                'has_income_data' => false,
            ],
            'account_flows' => [],
            'transactions' => new LengthAwarePaginator([], 0, 20),
        ];
    }

    /**
     * Compute filtered KPIs while excluding transfers from income, expense, and savings metrics.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array{total_income: float, total_expense: float, net_savings: float, savings_rate: float, transaction_count: int, transfer_volume: float}
     */
    private function buildKpis(int $familyId, array $filters): array
    {
        $query = $this->baseTransactionQuery($familyId);
        $this->applyCommonFilters($query, $filters);

        $stats = $query->selectRaw("
            COALESCE(SUM(CASE WHEN transactions.type = 'income' THEN transactions.amount ELSE 0 END), 0) AS total_income,
            COALESCE(SUM(CASE WHEN transactions.type = 'expense' THEN transactions.amount ELSE 0 END), 0) AS total_expense,
            COALESCE(SUM(CASE WHEN transactions.type = 'transfer' THEN transactions.amount ELSE 0 END), 0) AS transfer_volume,
            COUNT(*) AS transaction_count
        ")->first();

        $totalIncome = (float) ($stats->total_income ?? 0);
        $totalExpense = (float) ($stats->total_expense ?? 0);
        $netSavings = $totalIncome - $totalExpense;
        $savingsRate = $totalIncome > 0
            ? round(($netSavings / $totalIncome) * 100, 1)
            : 0.0;

        return [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_savings' => $netSavings,
            'savings_rate' => $savingsRate,
            'transaction_count' => (int) ($stats->transaction_count ?? 0),
            'transfer_volume' => (float) ($stats->transfer_volume ?? 0),
        ];
    }

    /**
     * Compute daily or monthly income vs expense trend series excluding transfers.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array{granularity: string, labels: array<int, string>, incomes: array<int, float>, expenses: array<int, float>, has_data: bool}
     */
    private function buildTrend(int $familyId, array $filters): array
    {
        $buckets = $this->generateTrendBuckets($filters['start_date'], $filters['end_date']);
        $dateFormat = $buckets['granularity'] === 'daily' ? '%Y-%m-%d' : '%Y-%m';

        $query = $this->baseTransactionQuery($familyId)
            ->whereIn('transactions.type', ['income', 'expense']);

        $this->applyCommonFilters($query, $filters);

        $rows = $query
            ->selectRaw("
                DATE_FORMAT(transactions.transaction_date, '{$dateFormat}') AS bucket_key,
                COALESCE(SUM(CASE WHEN transactions.type = 'income' THEN transactions.amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN transactions.type = 'expense' THEN transactions.amount ELSE 0 END), 0) AS total_expense
            ")
            ->groupBy('bucket_key')
            ->get()
            ->keyBy('bucket_key');

        $incomes = [];
        $expenses = [];
        $hasData = false;

        foreach ($buckets['keys'] as $key) {
            $row = $rows->get($key);
            $income = $row ? (float) $row->total_income : 0.0;
            $expense = $row ? (float) $row->total_expense : 0.0;

            if ($income > 0 || $expense > 0) {
                $hasData = true;
            }

            $incomes[] = $income;
            $expenses[] = $expense;
        }

        return [
            'granularity' => $buckets['granularity'],
            'labels' => $buckets['labels'],
            'incomes' => $incomes,
            'expenses' => $expenses,
            'has_data' => $hasData,
        ];
    }

    /**
     * Build ordered bucket keys and display labels for the trend chart.
     *
     * @return array{granularity: 'daily'|'monthly', keys: array<int, string>, labels: array<int, string>}
     */
    private function generateTrendBuckets(string $startDate, string $endDate): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $endDate)->startOfDay();
        $spanDays = $start->diffInDays($end) + 1;

        $keys = [];
        $labels = [];

        if ($spanDays <= self::DAILY_SPAN_LIMIT) {
            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $keys[] = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $cursor->addDay();
            }

            return [
                'granularity' => 'daily',
                'keys' => $keys,
                'labels' => $labels,
            ];
        }

        $cursor = $start->copy()->startOfMonth();
        $endMonth = $end->copy()->startOfMonth();

        while ($cursor->lte($endMonth)) {
            $keys[] = $cursor->format('Y-m');
            $labels[] = $cursor->format('M Y');
            $cursor->addMonth();
        }

        return [
            'granularity' => 'monthly',
            'keys' => $keys,
            'labels' => $labels,
        ];
    }

    /**
     * Compute category totals and share percentages for income and expense transactions.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array{expense_items: array<int, array<string, mixed>>, income_items: array<int, array<string, mixed>>, all_items: array<int, array<string, mixed>>, has_expense_data: bool, has_income_data: bool}
     */
    private function buildCategoryBreakdown(
        int $familyId,
        array $filters,
        float $totalIncome,
        float $totalExpense
    ): array {
        $query = $this->baseTransactionQuery($familyId)
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->whereIn('transactions.type', ['income', 'expense'])
            ->whereIn('categories.type', ['income', 'expense']);

        $this->applyCommonFilters($query, $filters);

        $rows = $query
            ->selectRaw('
                transactions.category_id,
                categories.name AS category_name,
                categories.type AS category_type,
                COUNT(*) AS tx_count,
                COALESCE(SUM(transactions.amount), 0) AS total
            ')
            ->groupBy('transactions.category_id', 'categories.name', 'categories.type')
            ->orderByDesc('total')
            ->get();

        $expenseItems = [];
        $incomeItems = [];
        $allItems = [];
        $expenseColorIndex = 0;
        $incomeColorIndex = 0;

        foreach ($rows as $row) {
            $total = (float) $row->total;
            $type = (string) $row->category_type;
            $denominator = $type === 'expense' ? $totalExpense : $totalIncome;
            $percentage = $denominator > 0 ? round(($total / $denominator) * 100, 1) : 0.0;

            if ($type === 'expense') {
                $color = self::CATEGORY_COLORS[$expenseColorIndex % count(self::CATEGORY_COLORS)];
                $expenseColorIndex++;
            } else {
                $color = self::CATEGORY_COLORS[$incomeColorIndex % count(self::CATEGORY_COLORS)];
                $incomeColorIndex++;
            }

            $item = [
                'name' => (string) $row->category_name,
                'type' => $type,
                'total' => $total,
                'percentage' => $percentage,
                'count' => (int) $row->tx_count,
                'color' => $color,
            ];

            if ($type === 'expense') {
                $expenseItems[] = $item;
            } else {
                $incomeItems[] = $item;
            }

            $allItems[] = $item;
        }

        return [
            'expense_items' => $expenseItems,
            'income_items' => $incomeItems,
            'all_items' => $allItems,
            'has_expense_data' => count($expenseItems) > 0,
            'has_income_data' => count($incomeItems) > 0,
        ];
    }

    /**
     * Compute inflow, outflow, net flow, and transaction counts per family account.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     * @return array<int, array{id: int, name: string, account_type: string, inflow: float, outflow: float, net_flow: float, transaction_count: int}>
     */
    private function buildAccountFlows(int $familyId, array $filters): array
    {
        $accountsQuery = DB::table('accounts')
            ->where('family_id', $familyId)
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('name');

        if ($filters['account_id'] !== null) {
            $accountsQuery->where('id', $filters['account_id']);
        }

        $accounts = $accountsQuery->get(['id', 'name', 'account_type']);

        if ($accounts->isEmpty()) {
            return [];
        }

        $primaryQuery = $this->baseTransactionQuery($familyId);
        $this->applyCommonFilters($primaryQuery, $filters);

        $primaryAggregates = $primaryQuery
            ->groupBy('transactions.account_id')
            ->selectRaw("
                transactions.account_id,
                COALESCE(SUM(CASE WHEN transactions.type = 'income' THEN transactions.amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN transactions.type = 'expense' THEN transactions.amount ELSE 0 END), 0) AS total_expense,
                COALESCE(SUM(CASE WHEN transactions.type = 'transfer' THEN transactions.amount ELSE 0 END), 0) AS transfers_out,
                COUNT(*) AS tx_count
            ")
            ->get()
            ->keyBy('account_id');

        $incomingQuery = $this->baseTransactionQuery($familyId)
            ->where('transactions.type', 'transfer')
            ->whereNotNull('transactions.transfer_account_id');
        $this->applyCommonFilters($incomingQuery, $filters);

        $incomingAggregates = $incomingQuery
            ->groupBy('transactions.transfer_account_id')
            ->selectRaw("
                transactions.transfer_account_id,
                COALESCE(SUM(transactions.amount), 0) AS transfers_in,
                COUNT(*) AS transfer_in_count
            ")
            ->get()
            ->keyBy('transfer_account_id');

        $flows = [];

        foreach ($accounts as $account) {
            $primary = $primaryAggregates->get($account->id);
            $incoming = $incomingAggregates->get($account->id);

            $income = $primary ? (float) $primary->total_income : 0.0;
            $expense = $primary ? (float) $primary->total_expense : 0.0;
            $transfersOut = $primary ? (float) $primary->transfers_out : 0.0;
            $transfersIn = $incoming ? (float) $incoming->transfers_in : 0.0;

            $inflow = $income + $transfersIn;
            $outflow = $expense + $transfersOut;
            $txCount = ($primary ? (int) $primary->tx_count : 0)
                + ($incoming ? (int) $incoming->transfer_in_count : 0);

            $flows[] = [
                'id' => (int) $account->id,
                'name' => (string) $account->name,
                'account_type' => (string) $account->account_type,
                'inflow' => $inflow,
                'outflow' => $outflow,
                'net_flow' => $inflow - $outflow,
                'transaction_count' => $txCount,
            ];
        }

        return $flows;
    }

    /**
     * Retrieve paginated matching transactions for the report ledger.
     *
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     */
    private function buildPaginatedTransactions(int $familyId, array $filters): LengthAwarePaginator
    {
        $query = Transaction::with(['category', 'user', 'account', 'transferAccount'])
            ->forFamily($familyId)
            ->notDeleted();

        $this->applyCommonFilters($query, $filters);

        return $query
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * Base query builder scoped to non-deleted family transactions.
     */
    private function baseTransactionQuery(int $familyId): QueryBuilder
    {
        return DB::table('transactions')
            ->where('transactions.family_id', $familyId)
            ->whereNull('transactions.deleted_at')
            ->where('transactions.is_deleted', false);
    }

    /**
     * Apply normalized report filters to either a Query Builder or Eloquent Builder.
     *
     * @param  QueryBuilder|EloquentBuilder  $query
     * @param  array{start_date: string, end_date: string, account_id: ?int, type: string, category_id: ?int}  $filters
     */
    private function applyCommonFilters(QueryBuilder|EloquentBuilder $query, array $filters): void
    {
        $query->whereBetween('transactions.transaction_date', [
            $filters['start_date'],
            $filters['end_date'],
        ]);

        if ($filters['type'] !== 'all') {
            $query->where('transactions.type', $filters['type']);
        }

        if ($filters['category_id'] !== null) {
            $query->where('transactions.category_id', $filters['category_id']);
        }

        if ($filters['account_id'] !== null) {
            $accountId = $filters['account_id'];
            $query->where(function ($q) use ($accountId): void {
                $q->where('transactions.account_id', $accountId)
                    ->orWhere('transactions.transfer_account_id', $accountId);
            });
        }
    }

    /**
     * Validate a strict Y-m-d calendar date string.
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

    /**
     * Convert a numeric input into a positive integer or null.
     */
    private function normalizePositiveInt(mixed $value): ?int
    {
        $filtered = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $filtered !== false ? (int) $filtered : null;
    }
}
