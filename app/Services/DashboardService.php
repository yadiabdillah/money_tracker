<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        protected AccountService $accountService
    ) {}

    /**
     * Palette for top expense category breakdown items.
     */
    private const CATEGORY_COLORS = [
        '#3b82f6',
        '#10b981',
        '#f59e0b',
        '#ef4444',
        '#8b5cf6',
    ];

    /**
     * Aggregate family-scoped financial metrics and recent activity for the dashboard.
     */
    public function getDashboardData(User $user, ?string $month = null): array
    {
        $selectedDate = $this->resolveMonth($month);
        $selectedMonth = $selectedDate->format('Y-m');
        $monthLabel = $selectedDate->format('F Y');
        $availableMonths = $this->buildAvailableMonths($selectedDate);

        if (!$user->family_id) {
            return $this->emptyDashboardData($selectedDate, $selectedMonth, $monthLabel, $availableMonths);
        }

        $familyId = (int) $user->family_id;
        $startDate = $selectedDate->copy()->startOfMonth()->toDateString();
        $endDate = $selectedDate->copy()->endOfMonth()->toDateString();

        $kpis = $this->buildKpis($familyId, $startDate, $endDate);
        $monthlyTrend = $this->buildMonthlyTrend($familyId, $selectedDate);
        $categoryBreakdown = $this->buildCategoryBreakdown($familyId, $startDate, $endDate, $kpis['total_expense']);

        $recentTransactions = Transaction::with(['category', 'user', 'account', 'transferAccount'])
            ->forFamily($familyId)
            ->notDeleted()
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $accounts = $this->accountService->getAccountsWithLiveBalances($familyId, true);

        return [
            'selected_month' => $selectedMonth,
            'month_label' => $monthLabel,
            'available_months' => $availableMonths,
            'kpis' => $kpis,
            'monthly_trend' => $monthlyTrend,
            'category_breakdown' => $categoryBreakdown,
            'recent_transactions' => $recentTransactions,
            'accounts' => $accounts,
        ];
    }

    /**
     * Normalize a Y-m month string or fall back to the current month.
     */
    private function resolveMonth(?string $month): Carbon
    {
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $parsed = Carbon::createFromFormat('Y-m', $month);
            if ($parsed !== false) {
                return $parsed->startOfMonth();
            }
        }

        return Carbon::now()->startOfMonth();
    }

    /**
     * Build the last 12 months list for the month selector.
     */
    private function buildAvailableMonths(Carbon $selectedDate): array
    {
        $now = Carbon::now()->startOfMonth();
        $months = [];
        $seen = [];

        for ($i = 0; $i < 12; $i++) {
            $cursor = $now->copy()->subMonths($i);
            $value = $cursor->format('Y-m');
            $months[] = [
                'value' => $value,
                'label' => $cursor->format('F Y'),
            ];
            $seen[$value] = true;
        }

        $selectedValue = $selectedDate->format('Y-m');
        if (!isset($seen[$selectedValue])) {
            $months[] = [
                'value' => $selectedValue,
                'label' => $selectedDate->format('F Y'),
            ];
        }

        return $months;
    }

    /**
     * Build safe zeroed payload when user has no family assigned.
     */
    private function emptyDashboardData(
        Carbon $selectedDate,
        string $selectedMonth,
        string $monthLabel,
        array $availableMonths
    ): array {
        $labels = [];
        for ($i = 5; $i >= 0; $i--) {
            $labels[] = $selectedDate->copy()->subMonths($i)->format('M Y');
        }

        return [
            'selected_month' => $selectedMonth,
            'month_label' => $monthLabel,
            'available_months' => $availableMonths,
            'kpis' => [
                'total_income' => 0.0,
                'total_expense' => 0.0,
                'net_balance' => 0.0,
                'transaction_count' => 0,
                'overall_balance' => 0.0,
                'family_members_count' => 0,
            ],
            'monthly_trend' => [
                'labels' => $labels,
                'incomes' => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0],
                'expenses' => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0],
                'has_data' => false,
            ],
            'category_breakdown' => [
                'items' => [],
                'has_data' => false,
            ],
            'recent_transactions' => new EloquentCollection(),
            'accounts' => new EloquentCollection(),
        ];
    }

    /**
     * Compute selected-month KPIs, all-time family balance, and active member count.
     */
    private function buildKpis(int $familyId, string $startDate, string $endDate): array
    {
        $monthStats = DB::table('transactions')
            ->where('family_id', $familyId)
            ->whereNull('deleted_at')
            ->where('is_deleted', false)
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense,
                COALESCE(SUM(CASE WHEN type IN ('income', 'expense') THEN 1 ELSE 0 END), 0) AS transaction_count
            ")
            ->first();

        $allTimeStats = DB::table('transactions')
            ->where('family_id', $familyId)
            ->whereNull('deleted_at')
            ->where('is_deleted', false)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->first();

        $initialBalanceSum = (float) DB::table('accounts')
            ->where('family_id', $familyId)
            ->sum('initial_balance');

        $familyMembersCount = (int) DB::table('users')
            ->where('family_id', $familyId)
            ->where('is_active', true)
            ->count();

        $totalIncome = (float) ($monthStats->total_income ?? 0);
        $totalExpense = (float) ($monthStats->total_expense ?? 0);
        $overallIncome = (float) ($allTimeStats->total_income ?? 0);
        $overallExpense = (float) ($allTimeStats->total_expense ?? 0);

        return [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_balance' => $totalIncome - $totalExpense,
            'transaction_count' => (int) ($monthStats->transaction_count ?? 0),
            'overall_balance' => $initialBalanceSum + $overallIncome - $overallExpense,
            'family_members_count' => $familyMembersCount,
        ];
    }

    /**
     * Compute 6-month income vs expense trend ending at the selected month.
     */
    private function buildMonthlyTrend(int $familyId, Carbon $selectedDate): array
    {
        $trendStart = $selectedDate->copy()->subMonths(5)->startOfMonth()->toDateString();
        $trendEnd = $selectedDate->copy()->endOfMonth()->toDateString();

        $rows = DB::table('transactions')
            ->where('family_id', $familyId)
            ->whereNull('deleted_at')
            ->where('is_deleted', false)
            ->whereBetween('transaction_date', [$trendStart, $trendEnd])
            ->selectRaw("
                DATE_FORMAT(transaction_date, '%Y-%m') AS month_key,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->groupBy('month_key')
            ->get()
            ->keyBy('month_key');

        $labels = [];
        $incomes = [];
        $expenses = [];
        $hasData = false;

        for ($i = 5; $i >= 0; $i--) {
            $cursor = $selectedDate->copy()->subMonths($i);
            $key = $cursor->format('Y-m');
            $row = $rows->get($key);

            $income = $row ? (float) $row->total_income : 0.0;
            $expense = $row ? (float) $row->total_expense : 0.0;

            if ($income > 0 || $expense > 0) {
                $hasData = true;
            }

            $labels[] = $cursor->format('M Y');
            $incomes[] = $income;
            $expenses[] = $expense;
        }

        return [
            'labels' => $labels,
            'incomes' => $incomes,
            'expenses' => $expenses,
            'has_data' => $hasData,
        ];
    }

    /**
     * Compute top 5 expense categories for the selected month.
     */
    private function buildCategoryBreakdown(
        int $familyId,
        string $startDate,
        string $endDate,
        float $totalExpense
    ): array {
        $rows = DB::table('transactions')
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->where('transactions.family_id', $familyId)
            ->whereNull('transactions.deleted_at')
            ->where('transactions.is_deleted', false)
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->selectRaw('transactions.category_id, categories.name AS category_name, SUM(transactions.amount) AS total')
            ->groupBy('transactions.category_id', 'categories.name')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $items = [];
        foreach ($rows as $index => $row) {
            $total = (float) $row->total;
            $percentage = $totalExpense > 0 ? round(($total / $totalExpense) * 100, 1) : 0.0;

            $items[] = [
                'name' => $row->category_name,
                'total' => $total,
                'percentage' => $percentage,
                'color' => self::CATEGORY_COLORS[$index % count(self::CATEGORY_COLORS)],
            ];
        }

        return [
            'items' => $items,
            'has_data' => count($items) > 0,
        ];
    }
}
