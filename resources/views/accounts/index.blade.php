@extends('layouts.app')

@section('title', 'Accounts')
@section('page-title', 'Accounts')

@section('topbar-actions')
    <div class="d-flex align-items-center gap-2">
        <button type="button"
                id="open-transfer-btn"
                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                title="Transfer Funds"
                aria-label="Transfer Funds"
                data-bs-toggle="modal"
                data-bs-target="#transferModal"
                data-transfer-url="{{ route('accounts.transfer') }}">
            <i class="bi bi-arrow-left-right"></i>
            <span class="d-none d-sm-inline">Transfer Funds</span>
        </button>

        <button type="button"
                id="add-account-btn"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                title="Add Account"
                aria-label="Add Account"
                data-bs-toggle="modal"
                data-bs-target="#accountModal"
                data-store-url="{{ route('accounts.store') }}">
            <i class="bi bi-plus-lg"></i>
            <span class="d-none d-sm-inline">Add Account</span>
        </button>
    </div>
@endsection

@section('content')
    @php
        $typeMeta = [
            'bank' => [
                'label' => 'Bank',
                'icon' => 'bi-bank',
                'badge' => 'bg-primary-subtle text-primary border border-primary-subtle',
                'iconBg' => 'bg-primary bg-opacity-10 text-primary',
            ],
            'ewallet' => [
                'label' => 'E-Wallet',
                'icon' => 'bi-phone',
                'badge' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                'iconBg' => 'bg-info bg-opacity-10 text-info',
            ],
            'cash' => [
                'label' => 'Cash',
                'icon' => 'bi-cash-stack',
                'badge' => 'bg-success-subtle text-success border border-success-subtle',
                'iconBg' => 'bg-success bg-opacity-10 text-success',
            ],
        ];
        $activeAccountsForTransfer = ($activeAccounts ?? $accounts)->where('is_active', true)->values();
    @endphp

    <div class="container-fluid px-0">
        <!-- Row 1: Summary Strip -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-total-balance">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0 overflow-hidden">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Balance</div>
                            @php $totalBalance = (float) ($summary['total_balance'] ?? 0); @endphp
                            <div class="h4 fw-bold {{ $totalBalance >= 0 ? 'text-primary' : 'text-danger' }} mb-0 text-truncate">
                                Rp {{ number_format($totalBalance, 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-wallet2 fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-total-accounts">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0 overflow-hidden">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Accounts</div>
                            <div class="h4 fw-bold text-dark mb-0">
                                {{ (int) ($summary['total_accounts'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-bank fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-active-accounts">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0 overflow-hidden">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Active Accounts</div>
                            <div class="h4 fw-bold text-success mb-0">
                                {{ (int) ($summary['active_accounts'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-check-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-default-account">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0 overflow-hidden">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Default Account</div>
                            <div class="h5 fw-bold text-dark mb-0 text-truncate">
                                {{ $summary['default_account_name'] ?? 'None' }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-warning bg-opacity-10 text-warning flex-shrink-0">
                            <i class="bi bi-star fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Filter Bar Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('accounts.index') }}" id="accounts-filter-form" class="row g-2 g-md-3 align-items-end">
                    <div class="col-12 col-md-4 col-xl-4">
                        <label for="filter-search" class="form-label small fw-semibold text-muted mb-1">Search</label>
                        <input type="text"
                               name="search"
                               id="filter-search"
                               class="form-control form-control-sm"
                               placeholder="Search account name or number..."
                               value="{{ $filters['search'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-4 col-xl-3">
                        <label for="filter-account-type" class="form-label small fw-semibold text-muted mb-1">Account Type</label>
                        <select name="account_type" id="filter-account-type" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            <option value="bank" @selected(($filters['account_type'] ?? '') === 'bank')>Bank</option>
                            <option value="ewallet" @selected(($filters['account_type'] ?? '') === 'ewallet')>E-Wallet</option>
                            <option value="cash" @selected(($filters['account_type'] ?? '') === 'cash')>Cash</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-4 col-xl-3">
                        <label for="filter-status" class="form-label small fw-semibold text-muted mb-1">Status</label>
                        <select name="status" id="filter-status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                        </select>
                    </div>

                    <div class="col-12 col-xl-2 d-flex gap-2">
                        <button type="submit" id="filter-submit-btn" class="btn btn-sm btn-primary flex-grow-1">
                            Filter
                        </button>
                        <a href="{{ route('accounts.index') }}" id="filter-reset-btn" class="btn btn-sm btn-outline-secondary">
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
                        <div class="fw-semibold mb-1">Unable to process account request:</div>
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

        <!-- Row 3: Account Balance Cards Grid -->
        @if ($accounts->isEmpty())
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5 px-3 text-muted">
                    <i class="bi bi-bank fs-1 d-block mb-2 opacity-50"></i>
                    <p class="fw-semibold mb-1">No accounts found</p>
                    <small class="d-block mb-3">
                        Try adjusting your filters or add a new bank, e-wallet, or cash account.
                    </small>
                    <div class="d-flex justify-content-center gap-2">
                        @if (array_filter($filters ?? []))
                            <a href="{{ route('accounts.index') }}" class="btn btn-sm btn-outline-secondary">
                                Reset Filters
                            </a>
                        @endif
                        <button type="button"
                                id="empty-add-account-btn"
                                class="btn btn-sm btn-primary"
                                onclick="document.getElementById('add-account-btn')?.click()">
                            <i class="bi bi-plus-lg me-1"></i> Add Account
                        </button>
                    </div>
                </div>
            </div>
        @else
            <div class="row g-3 g-md-4" id="accounts-grid">
                @foreach ($accounts as $account)
                    @php
                        $meta = $typeMeta[$account->account_type] ?? $typeMeta['bank'];
                        $liveBalance = (float) ($account->live_balance ?? $account->initial_balance ?? 0);
                        $initialBalance = (float) ($account->initial_balance ?? 0);
                        $txCount = (int) ($account->transactions_count ?? 0);
                        $deleteSummary = $account->name . ' (' . $meta['label'] . ')';
                    @endphp
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card border-0 shadow-sm h-100 {{ $account->is_active ? '' : 'opacity-75' }}"
                             id="account-card-{{ $account->id }}"
                             data-account-id="{{ $account->id }}">
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                                    <div class="d-flex align-items-center gap-3 min-w-0 overflow-hidden flex-grow-1">
                                        <span class="kpi-icon {{ $meta['iconBg'] }} flex-shrink-0">
                                            <i class="bi {{ $meta['icon'] }} fs-4"></i>
                                        </span>
                                        <div class="min-w-0 overflow-hidden">
                                            <h5 class="fw-bold text-dark mb-0 text-truncate">{{ $account->name }}</h5>
                                            <div class="small text-muted text-truncate">
                                                {{ $account->account_number ?: 'No account number' }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <span class="badge {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                                        @if ($account->is_default)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Default</span>
                                        @endif
                                        @if ($account->is_active)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="bg-light rounded-3 p-3 mb-3">
                                    <div class="text-muted small fw-semibold text-uppercase mb-1">Live Balance</div>
                                    <div class="h4 fw-bold {{ $liveBalance >= 0 ? 'text-dark' : 'text-danger' }} mb-0 text-truncate">
                                        Rp {{ number_format($liveBalance, 0, ',', '.') }}
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-1 small text-muted mt-auto">
                                    <span>Initial: Rp {{ number_format($initialBalance, 0, ',', '.') }}</span>
                                    <span>{{ $txCount }} {{ \Illuminate\Support\Str::plural('transaction', $txCount) }}</span>
                                </div>
                            </div>

                            <div class="card-footer bg-white border-top py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 btn-transfer-from-account"
                                        data-from-account-id="{{ $account->id }}"
                                        @disabled(!$account->is_active || $activeAccountsForTransfer->count() < 2)>
                                    <i class="bi bi-arrow-left-right"></i>
                                    <span>Transfer</span>
                                </button>

                                <div class="d-inline-flex align-items-center gap-1">
                                    <form method="POST"
                                          action="{{ route('accounts.toggle', $account) }}"
                                          class="d-inline toggle-account-form">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="btn btn-sm {{ $account->is_active ? 'btn-outline-warning' : 'btn-outline-success' }} btn-toggle-account"
                                                title="{{ $account->is_default && $account->is_active ? 'Default account cannot be deactivated' : ($account->is_active ? 'Deactivate account' : 'Activate account') }}"
                                                aria-label="{{ $account->is_active ? 'Deactivate account' : 'Activate account' }}"
                                                @disabled($account->is_default && $account->is_active)>
                                            <i class="bi {{ $account->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                        </button>
                                    </form>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary btn-edit-account"
                                            title="Edit account"
                                            aria-label="Edit account"
                                            data-action="{{ route('accounts.update', $account) }}"
                                            data-name="{{ $account->name }}"
                                            data-account-type="{{ $account->account_type }}"
                                            data-account-number="{{ $account->account_number ?? '' }}"
                                            data-initial-balance="{{ number_format($initialBalance, 2, '.', '') }}"
                                            data-is-default="{{ $account->is_default ? '1' : '0' }}"
                                            data-is-active="{{ $account->is_active ? '1' : '0' }}">
                                        <i class="bi bi-pencil"></i>
                                    </button>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger btn-delete-account"
                                            title="{{ $account->is_default ? 'Default account cannot be deleted' : ($txCount > 0 ? 'Accounts with existing transactions cannot be deleted' : 'Delete account') }}"
                                            aria-label="Delete account"
                                            data-action="{{ route('accounts.destroy', $account) }}"
                                            data-summary="{{ $deleteSummary }}"
                                            @disabled($account->is_default || $txCount > 0)>
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Add / Edit Account Modal -->
    <div class="modal fade" id="accountModal" tabindex="-1" aria-labelledby="accountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('accounts.store') }}" id="account-form">
                    @csrf
                    <input type="hidden" name="_method" id="acc-method-input" value="POST">

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold" id="accountModalLabel">Add Account</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="acc-name" class="form-label fw-semibold small">Account Name <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="name"
                                   id="acc-name"
                                   class="form-control"
                                   maxlength="80"
                                   placeholder="e.g., BCA Main, GoPay, Cash Wallet"
                                   required>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="acc-type" class="form-label fw-semibold small">Account Type <span class="text-danger">*</span></label>
                                <select name="account_type" id="acc-type" class="form-select" required>
                                    <option value="bank">Bank</option>
                                    <option value="ewallet">E-Wallet</option>
                                    <option value="cash">Cash</option>
                                </select>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="acc-number" class="form-label fw-semibold small">Account / Reference No.</label>
                                <input type="text"
                                       name="account_number"
                                       id="acc-number"
                                       class="form-control"
                                       maxlength="50"
                                       placeholder="Optional (e.g., **** 1234)">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="acc-initial-balance" class="form-label fw-semibold small">Initial Balance (Rp) <span class="text-danger">*</span></label>
                            <input type="number"
                                   name="initial_balance"
                                   id="acc-initial-balance"
                                   class="form-control"
                                   step="0.01"
                                   min="0"
                                   max="999999999999.99"
                                   value="0.00"
                                   required>
                        </div>

                        <div class="mb-2">
                            <input type="hidden" name="is_default" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input"
                                       type="checkbox"
                                       role="switch"
                                       name="is_default"
                                       id="acc-is-default"
                                       value="1">
                                <label class="form-check-label fw-semibold small" for="acc-is-default">
                                    Set as default family account
                                </label>
                            </div>
                        </div>

                        <div class="mb-0">
                            <input type="hidden" name="is_active" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input"
                                       type="checkbox"
                                       role="switch"
                                       name="is_active"
                                       id="acc-is-active"
                                       value="1"
                                       checked>
                                <label class="form-check-label fw-semibold small" for="acc-is-active">
                                    Active (available for transactions and transfers)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="acc-submit-btn" class="btn btn-primary">Save Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Transfer Funds Modal -->
    <div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('accounts.transfer') }}" id="transfer-form">
                    @csrf

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold" id="transferModalLabel">Transfer Funds</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        @if ($activeAccountsForTransfer->count() < 2)
                            <div class="alert alert-warning small mb-3" role="alert">
                                <i class="bi bi-info-circle me-1"></i>
                                You need at least 2 active accounts to transfer funds.
                            </div>
                        @endif

                        <div class="mb-3">
                            <label for="transfer-from-account-id" class="form-label fw-semibold small">From Account <span class="text-danger">*</span></label>
                            <select name="from_account_id" id="transfer-from-account-id" class="form-select" required>
                                <option value="">Select source account...</option>
                                @foreach ($activeAccountsForTransfer as $account)
                                    <option value="{{ $account->id }}">
                                        {{ $account->name }} (Rp {{ number_format((float) ($account->live_balance ?? 0), 0, ',', '.') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="transfer-to-account-id" class="form-label fw-semibold small">To Account <span class="text-danger">*</span></label>
                            <select name="to_account_id" id="transfer-to-account-id" class="form-select" required>
                                <option value="">Select destination account...</option>
                                @foreach ($activeAccountsForTransfer as $account)
                                    <option value="{{ $account->id }}">
                                        {{ $account->name }} (Rp {{ number_format((float) ($account->live_balance ?? 0), 0, ',', '.') }})
                                    </option>
                                @endforeach
                            </select>
                            <div id="transfer-same-account-feedback" class="invalid-feedback">
                                Destination account must be different from source account.
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="transfer-amount" class="form-label fw-semibold small">Amount (Rp) <span class="text-danger">*</span></label>
                                <input type="number"
                                       name="amount"
                                       id="transfer-amount"
                                       class="form-control"
                                       step="0.01"
                                       min="0.01"
                                       max="999999999999.99"
                                       placeholder="0.00"
                                       required>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="transfer-date" class="form-label fw-semibold small">Date <span class="text-danger">*</span></label>
                                <input type="date"
                                       name="transaction_date"
                                       id="transfer-date"
                                       class="form-control"
                                       value="{{ now()->format('Y-m-d') }}"
                                       required>
                            </div>
                        </div>

                        <div class="mb-0">
                            <label for="transfer-description" class="form-label fw-semibold small">Note / Description</label>
                            <input type="text"
                                   name="description"
                                   id="transfer-description"
                                   class="form-control"
                                   maxlength="200"
                                   placeholder="Optional transfer note (max 200 characters)">
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit"
                                id="transfer-submit-btn"
                                class="btn btn-primary"
                                @disabled($activeAccountsForTransfer->count() < 2)>
                            Transfer Funds
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Account Confirmation Modal -->
    <div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-labelledby="deleteAccountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="" id="delete-account-form">
                    @csrf
                    @method('DELETE')

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold text-danger" id="deleteAccountModalLabel">Delete Account</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <p class="small text-muted mb-2">Are you sure you want to delete this account?</p>
                        <div class="small fw-semibold text-dark bg-light border rounded p-2 mb-0" id="delete-account-summary"></div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="delete-acc-submit-btn" class="btn btn-sm btn-danger">Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
