@extends('layouts.app')

@section('title', 'Transactions')
@section('page-title', 'Transactions')

@section('topbar-actions')
    <button type="button"
            id="add-transaction-btn"
            class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
            data-bs-toggle="modal"
            data-bs-target="#transactionModal"
            data-store-url="{{ route('transactions.store') }}">
        <i class="bi bi-plus-lg"></i>
        <span>Add Transaction</span>
    </button>
@endsection

@section('content')
    <div class="container-fluid px-0">
        <!-- Row 1: Filtered Summary Strip -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-income">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Filtered Income</div>
                            <div class="h4 fw-bold text-success mb-0 text-truncate">
                                Rp {{ number_format((float) ($summary['total_income'] ?? 0), 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-arrow-down-left-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-expense">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Filtered Expenses</div>
                            <div class="h4 fw-bold text-danger mb-0 text-truncate">
                                Rp {{ number_format((float) ($summary['total_expense'] ?? 0), 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-danger bg-opacity-10 text-danger flex-shrink-0">
                            <i class="bi bi-arrow-up-right-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                @php $netBalance = (float) ($summary['net_balance'] ?? 0); @endphp
                <div class="card border-0 shadow-sm h-100" id="summary-net">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Filtered Net</div>
                            <div class="h4 fw-bold {{ $netBalance >= 0 ? 'text-primary' : 'text-danger' }} mb-0 text-truncate">
                                Rp {{ number_format($netBalance, 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-wallet2 fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-count">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Matching Records</div>
                            <div class="h4 fw-bold text-dark mb-0">
                                {{ (int) ($summary['total_count'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-receipt fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Filter Bar Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('transactions.index') }}" id="transactions-filter-form" class="row g-2 g-md-3 align-items-end">
                    <div class="col-12 col-md-6 col-xl-3">
                        <label for="filter-search" class="form-label small fw-semibold text-muted mb-1">Search</label>
                        <input type="text"
                               name="search"
                               id="filter-search"
                               class="form-control form-control-sm"
                               placeholder="Search description, category, or account..."
                               value="{{ $filters['search'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-3 col-xl-3">
                        <label for="filter-account-id" class="form-label small fw-semibold text-muted mb-1">Account</label>
                        <select name="account_id" id="filter-account-id" class="form-select form-select-sm">
                            <option value="">All Accounts</option>
                            @foreach (($accounts ?? collect()) as $account)
                                <option value="{{ $account->id }}" @selected((string) ($filters['account_id'] ?? '') === (string) $account->id)>
                                    {{ $account->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-md-3 col-xl-3">
                        <label for="filter-type" class="form-label small fw-semibold text-muted mb-1">Type</label>
                        <select name="type" id="filter-type" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            <option value="income" @selected(($filters['type'] ?? '') === 'income')>Income</option>
                            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>Expense</option>
                            <option value="transfer" @selected(($filters['type'] ?? '') === 'transfer')>Transfer</option>
                        </select>
                    </div>

                    <div class="col-12 col-md-4 col-xl-3">
                        <label for="filter-category-id" class="form-label small fw-semibold text-muted mb-1">Category</label>
                        <select name="category_id" id="filter-category-id" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                                    {{ $category->name }} ({{ ucfirst($category->type) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-md-4 col-xl-3">
                        <label for="filter-start-date" class="form-label small fw-semibold text-muted mb-1">Start Date</label>
                        <input type="date"
                               name="start_date"
                               id="filter-start-date"
                               class="form-control form-control-sm"
                               value="{{ $filters['start_date'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-4 col-xl-3">
                        <label for="filter-end-date" class="form-label small fw-semibold text-muted mb-1">End Date</label>
                        <input type="date"
                               name="end_date"
                               id="filter-end-date"
                               class="form-control form-control-sm"
                               value="{{ $filters['end_date'] ?? '' }}">
                    </div>

                    <div class="col-12 col-md-4 col-xl-2 d-flex gap-2">
                        <button type="submit" id="filter-submit-btn" class="btn btn-sm btn-primary flex-grow-1">
                            Filter
                        </button>
                        <a href="{{ route('transactions.index') }}" id="filter-reset-btn" class="btn btn-sm btn-outline-secondary">
                            Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Validation Error Banner -->
        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <div class="d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div>
                        <div class="fw-semibold mb-1">Unable to save transaction:</div>
                        <ul class="mb-0 ps-3 small">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <!-- Row 3: Transactions Table Card -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="card-title fw-bold mb-0">Transaction Ledger</h5>
                    <small class="text-muted">Family income and expense records</small>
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
                        <small class="d-block mb-3">
                            Try adjusting your filters or record a new family transaction.
                        </small>
                        <div class="d-flex justify-content-center gap-2">
                            @if (array_filter($filters ?? []))
                                <a href="{{ route('transactions.index') }}" class="btn btn-sm btn-outline-secondary">
                                    Reset Filters
                                </a>
                            @endif
                            <button type="button"
                                    id="empty-add-transaction-btn"
                                    class="btn btn-sm btn-primary"
                                    onclick="document.getElementById('add-transaction-btn')?.click()">
                                <i class="bi bi-plus-lg me-1"></i> Add Transaction
                            </button>
                        </div>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="transactions-table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="ps-3">Date</th>
                                    <th scope="col">Account</th>
                                    <th scope="col">Category</th>
                                    <th scope="col">Description</th>
                                    <th scope="col">Member</th>
                                    <th scope="col">Type</th>
                                    <th scope="col" class="text-end">Amount</th>
                                    <th scope="col" class="text-end pe-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $transaction)
                                    @php
                                        $formattedDate = \Carbon\Carbon::parse($transaction->transaction_date)->format('d M Y');
                                        $rawDate = \Carbon\Carbon::parse($transaction->transaction_date)->format('Y-m-d');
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
                                        $deleteSummary = $isTransfer
                                            ? ($fromAccountName . ' → ' . $toAccountName . ' — ' . $formattedAmount . ' (' . $formattedDate . ')')
                                            : ($categoryName . ' — ' . $formattedAmount . ' (' . $formattedDate . ')');
                                    @endphp
                                    <tr>
                                        <td class="ps-3 text-nowrap small text-muted">
                                            {{ $formattedDate }}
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
                                        <td class="text-truncate" style="max-width: 260px;">
                                            {{ $transaction->description ?: '-' }}
                                        </td>
                                        <td class="small text-muted text-nowrap">
                                            {{ $transaction->user->name ?? 'Unknown' }}
                                        </td>
                                        <td class="text-nowrap">
                                            <span class="badge {{ $typeBadgeClass }}">
                                                {{ ucfirst($transaction->type) }}
                                            </span>
                                        </td>
                                        <td class="text-end fw-semibold text-nowrap {{ $amountColorClass }}">
                                            {{ $formattedAmount }}
                                        </td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                @if (!$isTransfer)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary btn-edit-transaction"
                                                            title="Edit transaction"
                                                            aria-label="Edit transaction"
                                                            data-action="{{ route('transactions.update', $transaction) }}"
                                                            data-type="{{ $transaction->type }}"
                                                            data-account-id="{{ $transaction->account_id }}"
                                                            data-category-id="{{ $transaction->category_id }}"
                                                            data-amount="{{ number_format((float) $transaction->amount, 2, '.', '') }}"
                                                            data-date="{{ $rawDate }}"
                                                            data-description="{{ $transaction->description ?? '' }}">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                @endif
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger btn-delete-transaction"
                                                        title="Delete transaction"
                                                        aria-label="Delete transaction"
                                                        data-action="{{ route('transactions.destroy', $transaction) }}"
                                                        data-summary="{{ $deleteSummary }}">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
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

    <!-- Add / Edit Transaction Modal -->
    <div class="modal fade" id="transactionModal" tabindex="-1" aria-labelledby="transactionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('transactions.store') }}" id="transaction-form">
                    @csrf
                    <input type="hidden" name="_method" id="tx-method-input" value="POST">

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold" id="transactionModalLabel">Add Transaction</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="tx-account-id" class="form-label fw-semibold small">Account <span class="text-danger">*</span></label>
                            <select name="account_id" id="tx-account-id" class="form-select" required>
                                <option value="">Select account...</option>
                                @foreach (($accounts ?? collect()) as $account)
                                    <option value="{{ $account->id }}" data-default="{{ $account->is_default ? '1' : '0' }}" @selected($account->is_default)>
                                        {{ $account->name }} ({{ ucfirst($account->account_type) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="tx-type" class="form-label fw-semibold small">Type <span class="text-danger">*</span></label>
                            <select name="type" id="tx-type" class="form-select" required>
                                <option value="expense">Expense</option>
                                <option value="income">Income</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="tx-category-id" class="form-label fw-semibold small">Category <span class="text-danger">*</span></label>
                            <select name="category_id" id="tx-category-id" class="form-select" required>
                                <option value="">Select category...</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" data-type="{{ $category->type }}">
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="tx-amount" class="form-label fw-semibold small">Amount (Rp) <span class="text-danger">*</span></label>
                                <input type="number"
                                       name="amount"
                                       id="tx-amount"
                                       class="form-control"
                                       step="0.01"
                                       min="0.01"
                                       max="999999999999.99"
                                       placeholder="0.00"
                                       required>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="tx-date" class="form-label fw-semibold small">Date <span class="text-danger">*</span></label>
                                <input type="date"
                                       name="transaction_date"
                                       id="tx-date"
                                       class="form-control"
                                       value="{{ now()->format('Y-m-d') }}"
                                       required>
                            </div>
                        </div>

                        <div class="mb-0">
                            <label for="tx-description" class="form-label fw-semibold small">Description</label>
                            <input type="text"
                                   name="description"
                                   id="tx-description"
                                   class="form-control"
                                   maxlength="200"
                                   placeholder="Optional description (max 200 characters)">
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="tx-submit-btn" class="btn btn-primary">Save Transaction</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteTransactionModal" tabindex="-1" aria-labelledby="deleteTransactionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="" id="delete-transaction-form">
                    @csrf
                    @method('DELETE')

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold text-danger" id="deleteTransactionModalLabel">Delete Transaction</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <p class="small text-muted mb-2">Are you sure you want to delete this transaction?</p>
                        <div class="small fw-semibold text-dark bg-light border rounded p-2 mb-0" id="delete-transaction-summary"></div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="delete-tx-submit-btn" class="btn btn-sm btn-danger">Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
