@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('topbar-actions')
    <form method="GET" action="{{ route('dashboard') }}" id="month-filter-form" class="d-flex align-items-center mb-0">
        <select name="month"
                id="month-filter-select"
                class="form-select form-select-sm"
                aria-label="Filter dashboard by month"
                onchange="this.form.submit()">
            @foreach ($available_months as $monthOption)
                <option value="{{ $monthOption['value'] }}" @selected($selected_month === $monthOption['value'])>
                    {{ $monthOption['label'] }}
                </option>
            @endforeach
        </select>
    </form>
@endsection

@section('content')
    <div class="container-fluid px-0">
        <!-- Row 1: KPI Summary Cards -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="kpi-income">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Income</div>
                            <div class="h4 fw-bold text-success mb-1 text-truncate">
                                Rp {{ number_format($kpis['total_income'], 0, ',', '.') }}
                            </div>
                            <div class="text-muted small">{{ $month_label }}</div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-arrow-down-left-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="kpi-expense">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Expenses</div>
                            <div class="h4 fw-bold text-danger mb-1 text-truncate">
                                Rp {{ number_format($kpis['total_expense'], 0, ',', '.') }}
                            </div>
                            <div class="text-muted small">{{ $month_label }}</div>
                        </div>
                        <div class="kpi-icon bg-danger bg-opacity-10 text-danger flex-shrink-0">
                            <i class="bi bi-arrow-up-right-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="kpi-balance">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Net Balance</div>
                            <div class="h4 fw-bold {{ $kpis['net_balance'] >= 0 ? 'text-primary' : 'text-danger' }} mb-1 text-truncate">
                                Rp {{ number_format($kpis['net_balance'], 0, ',', '.') }}
                            </div>
                            <div class="text-muted small text-truncate">
                                Overall: Rp {{ number_format($kpis['overall_balance'], 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-wallet2 fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="kpi-transactions">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Transactions</div>
                            <div class="h4 fw-bold text-dark mb-1">
                                {{ $kpis['transaction_count'] }}
                            </div>
                            <div class="text-muted small">
                                {{ $kpis['family_members_count'] }} family member(s)
                            </div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-receipt fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Account Balances Strip -->
        <div class="card border-0 shadow-sm mb-4" id="dashboard-account-balances">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="card-title fw-bold mb-0">Account Balances</h5>
                    <small class="text-muted">Active family accounts &amp; live balances</small>
                </div>
                <a href="{{ route('accounts.index') }}" class="btn btn-sm btn-outline-primary">
                    Manage Accounts
                </a>
            </div>
            <div class="card-body">
                @if (($accounts ?? collect())->isEmpty())
                    <div class="text-center py-3 text-muted small">
                        No active accounts found. <a href="{{ route('accounts.index') }}">Create an account</a> to get started.
                    </div>
                @else
                    @php
                        $accountTypeBadges = [
                            'bank' => ['label' => 'Bank', 'icon' => 'bi-bank', 'badge' => 'bg-primary-subtle text-primary border border-primary-subtle'],
                            'ewallet' => ['label' => 'E-Wallet', 'icon' => 'bi-phone', 'badge' => 'bg-info-subtle text-info-emphasis border border-info-subtle'],
                            'cash' => ['label' => 'Cash', 'icon' => 'bi-cash-stack', 'badge' => 'bg-success-subtle text-success border border-success-subtle'],
                        ];
                    @endphp
                    <div class="row g-3">
                        @foreach ($accounts as $account)
                            @php
                                $accMeta = $accountTypeBadges[$account->account_type] ?? $accountTypeBadges['bank'];
                                $accBalance = (float) ($account->live_balance ?? $account->initial_balance ?? 0);
                            @endphp
                            <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
                                <div class="border rounded-3 p-3 h-100 bg-light bg-opacity-50" data-dashboard-account-id="{{ $account->id }}">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                        <span class="d-inline-flex align-items-center gap-1 fw-semibold text-dark text-truncate">
                                            <i class="bi {{ $accMeta['icon'] }} text-primary"></i>
                                            <span class="text-truncate">{{ $account->name }}</span>
                                        </span>
                                        <span class="badge {{ $accMeta['badge'] }} flex-shrink-0">{{ $accMeta['label'] }}</span>
                                    </div>
                                    <div class="h5 fw-bold {{ $accBalance >= 0 ? 'text-dark' : 'text-danger' }} mb-0 text-truncate">
                                        Rp {{ number_format($accBalance, 0, ',', '.') }}
                                    </div>
                                    @if ($account->is_default)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mt-2">Default</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Row 2: Charts -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Income vs Expense Trend</h5>
                            <small class="text-muted">6-month cashflow overview</small>
                        </div>
                        <span class="badge bg-light text-secondary border">Last 6 Months</span>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        @if ($monthly_trend['has_data'])
                            <div class="chart-wrapper position-relative">
                                <canvas id="incomeExpenseChart" height="280"></canvas>
                            </div>
                        @else
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-bar-chart fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No financial trend data yet</p>
                                <small>Record income or expense transactions to view your 6-month trend.</small>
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
                            <small class="text-muted">Top 5 categories</small>
                        </div>
                        <span class="badge bg-light text-secondary border">{{ $month_label }}</span>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        @if ($category_breakdown['has_data'])
                            <div class="chart-wrapper position-relative mb-3">
                                <canvas id="categoryDoughnutChart" height="200"></canvas>
                            </div>
                            <div class="d-flex flex-column gap-2">
                                @foreach ($category_breakdown['items'] as $categoryItem)
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center small mb-1">
                                            <span class="fw-semibold text-dark text-truncate me-2">{{ $categoryItem['name'] }}</span>
                                            <span class="text-muted flex-shrink-0">
                                                Rp {{ number_format($categoryItem['total'], 0, ',', '.') }} ({{ $categoryItem['percentage'] }}%)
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
                                <p class="fw-semibold mb-1">No expenses recorded for {{ $month_label }}</p>
                                <small>Category breakdown appears once expenses are added.</small>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <script id="dashboard-chart-data" type="application/json">@json(['trend' => $monthly_trend, 'categories' => $category_breakdown])</script>

        <!-- Row 3: Recent Transactions & Family Workspace -->
        <div class="row g-3 g-md-4">
            <div class="col-12 col-xl-8">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                        <div>
                            <h5 class="card-title fw-bold mb-0">Recent Transactions</h5>
                            <small class="text-muted">Latest family activity (Last 10)</small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <a href="{{ route('transactions.index') }}" class="btn btn-sm btn-outline-primary">View All</a>
                            <a href="{{ route('transactions.index', ['action' => 'create']) }}" class="btn btn-sm btn-primary">+ Add</a>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        @if ($recent_transactions->isEmpty())
                            <div class="text-center py-5 px-3 text-muted">
                                <i class="bi bi-receipt fs-1 d-block mb-2 opacity-50"></i>
                                <p class="fw-semibold mb-1">No transactions recorded yet</p>
                                <small>Transactions added by you or your family members will appear here.</small>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col" class="ps-3">Date</th>
                                            <th scope="col">Category</th>
                                            <th scope="col">Description</th>
                                            <th scope="col">Member</th>
                                            <th scope="col" class="text-end pe-3">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($recent_transactions as $transaction)
                                            @php
                                                $isTransfer = $transaction->type === 'transfer';
                                                $transferLabel = ($transaction->account->name ?? 'Unknown') . ' → ' . ($transaction->transferAccount->name ?? 'Unknown');
                                                $amountSign = $transaction->type === 'income' ? '+' : ($transaction->type === 'expense' ? '-' : '');
                                                $amountClass = match ($transaction->type) {
                                                    'income' => 'text-success',
                                                    'transfer' => 'text-secondary',
                                                    default => 'text-danger',
                                                };
                                            @endphp
                                            <tr>
                                                <td class="ps-3 text-nowrap small text-muted">
                                                    {{ \Carbon\Carbon::parse($transaction->transaction_date)->format('d M Y') }}
                                                </td>
                                                <td>
                                                    @if ($isTransfer)
                                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                            Transfer
                                                        </span>
                                                    @else
                                                        <span class="badge bg-light text-dark border">
                                                            {{ $transaction->category->name ?? 'Uncategorized' }}
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="text-truncate" style="max-width: 240px;">
                                                    @if ($isTransfer)
                                                        <span class="small fw-medium text-dark">{{ $transferLabel }}</span>
                                                        @if ($transaction->description)
                                                            <span class="text-muted small"> — {{ $transaction->description }}</span>
                                                        @endif
                                                    @else
                                                        {{ $transaction->description ?: '-' }}
                                                    @endif
                                                </td>
                                                <td class="small text-muted text-nowrap">
                                                    {{ $transaction->user->name ?? 'Unknown' }}
                                                </td>
                                                <td class="text-end pe-3 fw-semibold text-nowrap {{ $amountClass }}">
                                                    {{ $amountSign }}Rp {{ number_format((float) $transaction->amount, 0, ',', '.') }}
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

            <div class="col-12 col-xl-4">
                <div class="card border-0 shadow-sm h-100" id="family-workspace-card">
                    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="card-title fw-bold mb-0">{{ $user->family->name ?? 'Default Household' }}</h5>
                            <small class="text-muted">Quick Actions &amp; Family Workspace</small>
                        </div>
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success" style="width: 38px; height: 38px;">
                            <i class="bi bi-house-door fs-5"></i>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="bg-light p-3 rounded-3 mb-3">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <span class="text-muted small">Family Invite Code</span>
                                <button type="button"
                                        id="copy-invite-btn"
                                        class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                        data-invite-code="{{ $user->family->invite_code ?? '' }}"
                                        @disabled(empty($user->family?->invite_code))>
                                    <i class="bi bi-clipboard"></i>
                                    <span>Copy</span>
                                </button>
                            </div>
                            <div class="h4 fw-bold font-monospace text-primary mb-0" id="family-invite-code">
                                {{ $user->family->invite_code ?? 'N/A' }}
                            </div>
                            <small class="text-muted d-block mt-1">
                                Share this code so family members can join via registration or Telegram Bot.
                            </small>
                        </div>

                        <div class="border-top pt-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted small">Account Role</span>
                                <span class="badge {{ $user->role === 'admin' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }}">
                                    {{ ucfirst($user->role) }}
                                </span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted small">Telegram Bot</span>
                                @if ($user->telegram_id)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Linked</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Not Linked Yet</span>
                                @endif
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted small">Email</span>
                                <span class="small fw-semibold text-dark text-truncate ms-2">{{ $user->email }}</span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="text-muted small">Member Since</span>
                                <span class="small text-dark">{{ $user->created_at?->format('M d, Y') ?? '-' }}</span>
                            </div>
                        </div>

                        <a href="{{ route('family.index') }}"
                           id="manage-family-btn"
                           class="btn btn-sm btn-outline-primary w-100 mt-3">
                            Manage Family
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
