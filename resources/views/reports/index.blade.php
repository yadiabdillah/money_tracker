@extends('layouts.app')

@section('title', 'Reports & Analytics')
@section('page-title', 'Reports & Analytics')

@section('topbar-actions')
    <a href="{{ route('reports.export', array_filter($filters ?? [], fn ($v) => $v !== null && $v !== '')) }}"
       id="export-csv-btn"
       class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1">
        <i class="bi bi-download"></i>
        <span>Export CSV</span>
    </a>
@endsection

@section('content')
    @php
        $totalIncome = (float) ($kpis['total_income'] ?? 0);
        $totalExpense = (float) ($kpis['total_expense'] ?? 0);
        $netSavings = (float) ($kpis['net_savings'] ?? 0);
        $savingsRate = (float) ($kpis['savings_rate'] ?? 0);
        $transactionCount = (int) ($kpis['transaction_count'] ?? 0);
        $transferVolume = (float) ($kpis['transfer_volume'] ?? 0);

        $periodStartLabel = !empty($filters['start_date'])
            ? \Carbon\Carbon::parse($filters['start_date'])->format('d M Y')
            : '-';
        $periodEndLabel = !empty($filters['end_date'])
            ? \Carbon\Carbon::parse($filters['end_date'])->format('d M Y')
            : '-';
        $periodLabel = $periodStartLabel . ' - ' . $periodEndLabel;

        $expenseItems = $category_breakdown['expense_items'] ?? [];
        $allCategoryItems = $category_breakdown['all_items'] ?? [];
        $accountFlows = $account_flows ?? [];
    @endphp

    <div class="container-fluid px-0">
        <!-- Row 1: KPI Summary Cards -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="report-kpi-income">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Income</div>
                            <div class="h4 fw-bold text-success mb-1 text-truncate">
                                Rp {{ number_format($totalIncome, 0, ',', '.') }}
                            </div>
                            <div class="text-muted small text-truncate">{{ $periodLabel }}</div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-arrow-down-left-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="report-kpi-expense">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Expenses</div>
                            <div class="h4 fw-bold text-danger mb-1 text-truncate">
                                Rp {{ number_format($totalExpense, 0, ',', '.') }}
                            </div>
                            <div class="text-muted small text-truncate">{{ $periodLabel }}</div>
                        </div>
                        <div class="kpi-icon bg-danger bg-opacity-10 text-danger flex-shrink-0">
                            <i class="bi bi-arrow-up-right-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="report-kpi-savings">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Net Savings</div>
                            <div class="h4 fw-bold {{ $netSavings >= 0 ? 'text-primary' : 'text-danger' }} mb-1 text-truncate">
                                Rp {{ number_format($netSavings, 0, ',', '.') }}
                            </div>
                            <div class="text-muted small text-truncate">
                                Transfers: Rp {{ number_format($transferVolume, 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-wallet2 fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="report-kpi-savings-rate">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Savings Rate</div>
                            <div class="h4 fw-bold {{ $savingsRate >= 0 ? 'text-dark' : 'text-danger' }} mb-1">
                                {{ number_format($savingsRate, 1) }}%
                            </div>
                            <div class="text-muted small">
                                {{ $transactionCount }} transaction(s)
                            </div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-percent fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Filter Bar Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('reports.index') }}" id="reports-filter-form" class="row g-2 g-md-3 align-items-end">
                    <div class="col-6 col-md-4 col-xl-2">
                        <label for="report-start-date" class="form-label small fw-semibold text-muted mb-1">Start Date</label>
                        <input type="date"
                               name="start_date"
                               id="report-start-date"
                               class="form-control form-control-sm"
                               value="{{ $filters['start_date'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-4 col-xl-2">
                        <label for="report-end-date" class="form-label small fw-semibold text-muted mb-1">End Date</label>
                        <input type="date"
                               name="end_date"
                               id="report-end-date"
                               class="form-control form-control-sm"
                               value="{{ $filters['end_date'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-4 col-xl-2">
                        <label for="report-account-id" class="form-label small fw-semibold text-muted mb-1">Account</label>
                        <select name="account_id" id="report-account-id" class="form-select form-select-sm">
                            <option value="">All Accounts</option>
                            @foreach (($accounts ?? collect()) as $account)
                                <option value="{{ $account->id }}" @selected((string) ($filters['account_id'] ?? '') === (string) $account->id)>
                                    {{ $account->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-md-4 col-xl-2">
                        <label for="report-type" class="form-label small fw-semibold text-muted mb-1">Type</label>
                        <select name="type" id="report-type" class="form-select form-select-sm">
                            <option value="all" @selected(($filters['type'] ?? 'all') === 'all')>All Types</option>
                            <option value="income" @selected(($filters['type'] ?? '') === 'income')>Income</option>
                            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>Expense</option>
                            <option value="transfer" @selected(($filters['type'] ?? '') === 'transfer')>Transfer</option>
                        </select>
                    </div>

                    <div class="col-12 col-md-4 col-xl-2">
                        <label for="report-category-id" class="form-label small fw-semibold text-muted mb-1">Category</label>
                        <select name="category_id" id="report-category-id" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            @foreach (($categories ?? collect()) as $category)
                                <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                                    {{ $category->name }} ({{ ucfirst($category->type) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-4 col-xl-2 d-flex gap-2">
                        <button type="submit" id="report-filter-submit-btn" class="btn btn-sm btn-primary flex-grow-1">
                            Apply Filters
                        </button>
                        <a href="{{ route('reports.index') }}" id="report-filter-reset-btn" class="btn btn-sm btn-outline-secondary">
                            Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Row 3: Charts -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Cashflow Trend</h5>
                            <small class="text-muted">Income vs expense for selected period</small>
                        </div>
                        <span class="badge bg-light text-secondary border">
                            {{ ucfirst($trend['granularity'] ?? 'daily') }}
                        </span>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        @if (!empty($trend['has_data']))
                            <div class="chart-wrapper position-relative">
                                <canvas id="reportsTrendChart" height="280"></canvas>
                            </div>
                        @else
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-bar-chart fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No cashflow trend data</p>
                                <small>Adjust your date range or filters to view income and expense trends.</small>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Expense by Category</h5>
                            <small class="text-muted">Category share breakdown</small>
                        </div>
                        <span class="badge bg-light text-secondary border">{{ count($expenseItems) }} categories</span>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        @if (!empty($category_breakdown['has_expense_data']) && count($expenseItems) > 0)
                            <div class="chart-wrapper position-relative mb-3">
                                <canvas id="reportsCategoryChart" height="200"></canvas>
                            </div>
                            <div class="d-flex flex-column gap-2">
                                @foreach (array_slice($expenseItems, 0, 5) as $categoryItem)
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center small mb-1">
                                            <span class="fw-semibold text-dark text-truncate me-2">{{ $categoryItem['name'] }}</span>
                                            <span class="text-muted flex-shrink-0">
                                                Rp {{ number_format((float) $categoryItem['total'], 0, ',', '.') }} ({{ $categoryItem['percentage'] }}%)
                                            </span>
                                        </div>
                                        <div class="progress" style="height: 6px;">
                                            <div class="progress-bar"
                                                 role="progressbar"
                                                 style="width: {{ $categoryItem['percentage'] }}%; background-color: {{ $categoryItem['color'] }};"
                                                 aria-valuenow="{{ $categoryItem['percentage'] }}"
                                                 aria-valuemin="0"
                                                 aria-valuemax="100"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-pie-chart fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No expense breakdown data</p>
                                <small>Expense distribution appears when matching expenses exist.</small>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <script id="reports-chart-data" type="application/json">@json(['trend' => $trend, 'categories' => $category_breakdown['expense_items']])</script>

        <!-- Row 4: Breakdown Tables -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Category Breakdown</h5>
                            <small class="text-muted">Income &amp; expense totals by category</small>
                        </div>
                        <span class="badge bg-light text-secondary border">{{ count($allCategoryItems) }} item(s)</span>
                    </div>
                    <div class="card-body p-0">
                        @if (empty($allCategoryItems))
                            <div class="text-center py-5 px-3 text-muted">
                                <i class="bi bi-tags fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No category activity</p>
                                <small>No income or expense category totals match your filters.</small>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" id="reports-category-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col" class="ps-3">Category</th>
                                            <th scope="col">Type</th>
                                            <th scope="col" class="text-end">Count</th>
                                            <th scope="col" class="text-end">Total</th>
                                            <th scope="col" class="text-end pe-3">Share</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($allCategoryItems as $item)
                                            @php
                                                $isIncomeCat = ($item['type'] ?? '') === 'income';
                                                $catBadgeClass = $isIncomeCat
                                                    ? 'bg-success-subtle text-success border border-success-subtle'
                                                    : 'bg-danger-subtle text-danger border border-danger-subtle';
                                            @endphp
                                            <tr>
                                                <td class="ps-3 fw-semibold text-dark">
                                                    {{ $item['name'] }}
                                                </td>
                                                <td>
                                                    <span class="badge {{ $catBadgeClass }}">
                                                        {{ ucfirst($item['type'] ?? 'expense') }}
                                                    </span>
                                                </td>
                                                <td class="text-end text-muted small">
                                                    {{ (int) ($item['count'] ?? 0) }}
                                                </td>
                                                <td class="text-end fw-semibold text-nowrap {{ $isIncomeCat ? 'text-success' : 'text-danger' }}">
                                                    Rp {{ number_format((float) ($item['total'] ?? 0), 0, ',', '.') }}
                                                </td>
                                                <td class="text-end pe-3 text-muted small text-nowrap">
                                                    {{ number_format((float) ($item['percentage'] ?? 0), 1) }}%
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Account Flow Summary</h5>
                            <small class="text-muted">Inflow, outflow, and net movement per account</small>
                        </div>
                        <span class="badge bg-light text-secondary border">{{ count($accountFlows) }} account(s)</span>
                    </div>
                    <div class="card-body p-0">
                        @if (empty($accountFlows))
                            <div class="text-center py-5 px-3 text-muted">
                                <i class="bi bi-bank fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No account flow data</p>
                                <small>Create or select an account to view cashflow movement.</small>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" id="reports-account-flow-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col" class="ps-3">Account</th>
                                            <th scope="col" class="text-end">Inflow</th>
                                            <th scope="col" class="text-end">Outflow</th>
                                            <th scope="col" class="text-end pe-3">Net Flow</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($accountFlows as $flow)
                                            @php
                                                $inflow = (float) ($flow['inflow'] ?? 0);
                                                $outflow = (float) ($flow['outflow'] ?? 0);
                                                $netFlow = (float) ($flow['net_flow'] ?? 0);
                                            @endphp
                                            <tr>
                                                <td class="ps-3">
                                                    <div class="fw-semibold text-dark">{{ $flow['name'] }}</div>
                                                    <small class="text-muted">
                                                        {{ ucfirst($flow['account_type'] ?? 'bank') }} &middot; {{ (int) ($flow['transaction_count'] ?? 0) }} tx
                                                    </small>
                                                </td>
                                                <td class="text-end text-success fw-semibold text-nowrap">
                                                    Rp {{ number_format($inflow, 0, ',', '.') }}
                                                </td>
                                                <td class="text-end text-danger fw-semibold text-nowrap">
                                                    Rp {{ number_format($outflow, 0, ',', '.') }}
                                                </td>
                                                <td class="text-end pe-3 fw-bold text-nowrap {{ $netFlow >= 0 ? 'text-primary' : 'text-danger' }}">
                                                    {{ $netFlow > 0 ? '+' : ($netFlow < 0 ? '-' : '') }}Rp {{ number_format(abs($netFlow), 0, ',', '.') }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 5: Detailed Transactions Ledger -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="card-title fw-bold mb-0">Filtered Transactions Ledger</h5>
                    <small class="text-muted">Detailed records included in this report</small>
                </div>
                @if ($transactions->total() > 0)
                    <span class="badge bg-light text-secondary border">
                        Showing {{ $transactions->firstItem() }}-{{ $transactions->lastItem() }} of {{ $transactions->total() }}
                    </span>
                @endif
            </div>

            <div class="card-body p-0">
                @if ($transactions->isEmpty())
                    <div class="text-center py-5 px-3 text-muted">
                        <i class="bi bi-receipt fs-1 d-block mb-2 opacity-50"></i>
                        <p class="fw-semibold mb-1">No transactions found</p>
                        <small class="d-block mb-3">Try adjusting your date range, account, type, or category filters.</small>
                        <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-secondary">
                            Reset Filters
                        </a>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="reports-transactions-table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="ps-3">Date</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Category</th>
                                    <th scope="col">Account</th>
                                    <th scope="col">Description</th>
                                    <th scope="col">Recorded By</th>
                                    <th scope="col" class="text-end pe-3">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $transaction)
                                    @php
                                        $formattedDate = \Carbon\Carbon::parse($transaction->transaction_date)->format('d M Y');
                                        $isTransfer = $transaction->type === 'transfer';
                                        $fromAccountName = $transaction->account->name ?? 'Unknown';
                                        $toAccountName = $transaction->transferAccount->name ?? 'Unknown';
                                        $categoryName = $isTransfer ? 'Transfer' : ($transaction->category->name ?? 'Uncategorized');
                                        $amountSign = $transaction->type === 'income' ? '+' : ($transaction->type === 'expense' ? '-' : '');
                                        $formattedAmount = $amountSign . 'Rp ' . number_format((float) $transaction->amount, 0, ',', '.');
                                        $typeBadgeClass = match ($transaction->type) {
                                            'income' => 'bg-success-subtle text-success border border-success-subtle',
                                            'transfer' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                            default => 'bg-danger-subtle text-danger border border-danger-subtle',
                                        };
                                        $amountColorClass = match ($transaction->type) {
                                            'income' => 'text-success',
                                            'transfer' => 'text-secondary',
                                            default => 'text-danger',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="ps-3 text-nowrap small text-muted">
                                            {{ $formattedDate }}
                                        </td>
                                        <td class="text-nowrap">
                                            <span class="badge {{ $typeBadgeClass }}">
                                                {{ ucfirst($transaction->type) }}
                                            </span>
                                        </td>
                                        <td>
                                            @if ($isTransfer)
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                    Transfer
                                                </span>
                                            @else
                                                <span class="badge bg-light text-dark border">
                                                    {{ $categoryName }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($isTransfer)
                                                <span class="small fw-medium text-dark">
                                                    {{ $fromAccountName }}
                                                    <i class="bi bi-arrow-right text-muted mx-1"></i>
                                                    {{ $toAccountName }}
                                                </span>
                                            @else
                                                <span class="badge bg-light text-dark border">
                                                    {{ $fromAccountName }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-truncate" style="max-width: 260px;">
                                            {{ $transaction->description ?: '-' }}
                                        </td>
                                        <td class="small text-muted text-nowrap">
                                            {{ $transaction->user->name ?? 'Unknown' }}
                                        </td>
                                        <td class="text-end pe-3 fw-semibold text-nowrap {{ $amountColorClass }}">
                                            {{ $formattedAmount }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($transactions->hasPages())
                <div class="card-footer bg-white border-top py-3">
                    {{ $transactions->withQueryString()->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
@endsection
