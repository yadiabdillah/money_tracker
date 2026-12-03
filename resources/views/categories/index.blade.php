@extends('layouts.app')

@section('title', 'Categories')
@section('page-title', 'Categories')

@section('topbar-actions')
    <button type="button"
            id="add-category-btn"
            class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
            data-bs-toggle="modal"
            data-bs-target="#categoryModal"
            data-store-url="{{ route('categories.store') }}">
        <i class="bi bi-plus-lg"></i>
        <span>Add Category</span>
    </button>
@endsection

@section('content')
    @php
        $iconOptions = [
            'bi-tag' => 'Tag / General',
            'bi-cup-hot' => 'Food & Drink',
            'bi-cart' => 'Groceries',
            'bi-car-front' => 'Transport',
            'bi-bag' => 'Shopping',
            'bi-receipt' => 'Bills & Invoices',
            'bi-lightning' => 'Utilities',
            'bi-house' => 'Housing',
            'bi-heart-pulse' => 'Healthcare',
            'bi-controller' => 'Entertainment',
            'bi-book' => 'Education',
            'bi-airplane' => 'Travel',
            'bi-cash-stack' => 'Salary',
            'bi-briefcase' => 'Business',
            'bi-graph-up-arrow' => 'Investment',
            'bi-piggy-bank' => 'Savings',
            'bi-gift' => 'Gift',
            'bi-plus-circle' => 'Other Income',
        ];
        $colorSwatches = [
            '#ef4444',
            '#f97316',
            '#f59e0b',
            '#10b981',
            '#14b8a6',
            '#0ea5e9',
            '#3b82f6',
            '#6366f1',
            '#8b5cf6',
            '#ec4899',
            '#64748b',
        ];
    @endphp

    <div class="container-fluid px-0">
        <!-- Row 1: Summary Strip -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-total-categories">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Total Categories</div>
                            <div class="h4 fw-bold text-dark mb-0">
                                {{ (int) ($summary['total_count'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-primary bg-opacity-10 text-primary flex-shrink-0">
                            <i class="bi bi-tags fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-system-categories">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">System Defaults</div>
                            <div class="h4 fw-bold text-secondary mb-0">
                                {{ (int) ($summary['system_count'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-secondary bg-opacity-10 text-secondary flex-shrink-0">
                            <i class="bi bi-shield-check fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-custom-categories">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Custom Family</div>
                            <div class="h4 fw-bold text-info mb-0">
                                {{ (int) ($summary['custom_count'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-info bg-opacity-10 text-info flex-shrink-0">
                            <i class="bi bi-palette fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100" id="summary-active-categories">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <div class="text-muted small fw-semibold text-uppercase mb-1">Active Categories</div>
                            <div class="h4 fw-bold text-success mb-0">
                                {{ (int) ($summary['active_count'] ?? 0) }}
                            </div>
                        </div>
                        <div class="kpi-icon bg-success bg-opacity-10 text-success flex-shrink-0">
                            <i class="bi bi-check-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Filter Bar Card -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('categories.index') }}" id="categories-filter-form" class="row g-2 g-md-3 align-items-end">
                    <div class="col-12 col-md-4 col-xl-4">
                        <label for="filter-search" class="form-label small fw-semibold text-muted mb-1">Search</label>
                        <input type="text"
                               name="search"
                               id="filter-search"
                               class="form-control form-control-sm"
                               placeholder="Search category name..."
                               value="{{ $filters['search'] ?? '' }}">
                    </div>

                    <div class="col-6 col-md-4 col-xl-3">
                        <label for="filter-type" class="form-label small fw-semibold text-muted mb-1">Type</label>
                        <select name="type" id="filter-type" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>Expense</option>
                            <option value="income" @selected(($filters['type'] ?? '') === 'income')>Income</option>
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
                        <a href="{{ route('categories.index') }}" id="filter-reset-btn" class="btn btn-sm btn-outline-secondary">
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
                        <div class="fw-semibold mb-1">Unable to save category:</div>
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

        <!-- Row 3: Categories Table Card -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="card-title fw-bold mb-0">Category Directory</h5>
                    <small class="text-muted">System defaults and custom family categories</small>
                </div>
                <span class="badge bg-light text-secondary border">
                    {{ $categories->count() }} {{ \Illuminate\Support\Str::plural('category', $categories->count()) }}
                </span>
            </div>

            <div class="card-body p-0">
                @if ($categories->isEmpty())
                    <div class="text-center py-5 px-3 text-muted">
                        <i class="bi bi-tags fs-1 d-block mb-2 opacity-50"></i>
                        <p class="fw-semibold mb-1">No categories found</p>
                        <small class="d-block mb-3">
                            Try adjusting your filters or create a custom category for your family.
                        </small>
                        <div class="d-flex justify-content-center gap-2">
                            @if (array_filter($filters ?? []))
                                <a href="{{ route('categories.index') }}" class="btn btn-sm btn-outline-secondary">
                                    Reset Filters
                                </a>
                            @endif
                            <button type="button"
                                    id="empty-add-category-btn"
                                    class="btn btn-sm btn-primary"
                                    onclick="document.getElementById('add-category-btn')?.click()">
                                <i class="bi bi-plus-lg me-1"></i> Add Category
                            </button>
                        </div>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="categories-table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="ps-3">Category</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Scope</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="text-end">Transactions</th>
                                    <th scope="col" class="text-end pe-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($categories as $category)
                                    @php
                                        $isSystem = $category->family_id === null;
                                        $catIcon = $category->icon ?: 'bi-tag';
                                        $catColor = $category->color ?: ($category->type === 'income' ? '#10b981' : '#64748b');
                                        $txCount = (int) ($category->transactions_count ?? 0);
                                        $deleteSummary = $category->name . ' (' . ucfirst($category->type) . ')';
                                    @endphp
                                    <tr>
                                        <td class="ps-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-light border flex-shrink-0"
                                                      style="width: 34px; height: 34px;">
                                                    <i class="bi {{ $catIcon }}" style="color: {{ $catColor }};"></i>
                                                </span>
                                                <div class="d-flex align-items-center gap-2 min-w-0">
                                                    <span class="rounded-circle d-inline-block flex-shrink-0"
                                                          style="width: 8px; height: 8px; background-color: {{ $catColor }};"></span>
                                                    <span class="fw-semibold text-dark text-truncate">{{ $category->name }}</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-nowrap">
                                            <span class="badge {{ $category->type === 'income' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' }}">
                                                {{ ucfirst($category->type) }}
                                            </span>
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($isSystem)
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                    System
                                                </span>
                                            @else
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                    Custom
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($category->is_active)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    Active
                                                </span>
                                            @else
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                    Inactive
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold text-nowrap">
                                            {{ $txCount }}
                                        </td>
                                        <td class="text-end pe-3 text-nowrap">
                                            @if ($isSystem)
                                                <span class="text-muted small fst-italic">Read-only</span>
                                            @else
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <form method="POST"
                                                          action="{{ route('categories.toggle', $category) }}"
                                                          class="d-inline toggle-category-form">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit"
                                                                class="btn btn-sm {{ $category->is_active ? 'btn-outline-warning' : 'btn-outline-success' }} btn-toggle-category"
                                                                title="{{ $category->is_active ? 'Deactivate category' : 'Activate category' }}"
                                                                aria-label="{{ $category->is_active ? 'Deactivate category' : 'Activate category' }}">
                                                            <i class="bi {{ $category->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                                        </button>
                                                    </form>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary btn-edit-category"
                                                            title="Edit category"
                                                            aria-label="Edit category"
                                                            data-action="{{ route('categories.update', $category) }}"
                                                            data-name="{{ $category->name }}"
                                                            data-type="{{ $category->type }}"
                                                            data-icon="{{ $catIcon }}"
                                                            data-color="{{ $catColor }}"
                                                            data-is-active="{{ $category->is_active ? '1' : '0' }}"
                                                            data-has-transactions="{{ $txCount > 0 ? '1' : '0' }}">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-danger btn-delete-category"
                                                            title="Delete category"
                                                            aria-label="Delete category"
                                                            data-action="{{ route('categories.destroy', $category) }}"
                                                            data-summary="{{ $deleteSummary }}">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </div>
                                            @endif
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

    <!-- Add / Edit Category Modal -->
    <div class="modal fade" id="categoryModal" tabindex="-1" aria-labelledby="categoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="{{ route('categories.store') }}" id="category-form">
                    @csrf
                    <input type="hidden" name="_method" id="cat-method-input" value="POST">
                    <input type="hidden" name="type" id="cat-type-hidden" value="expense" disabled>

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold" id="categoryModalLabel">Add Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="cat-name" class="form-label fw-semibold small">Name <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="name"
                                   id="cat-name"
                                   class="form-control"
                                   maxlength="50"
                                   placeholder="e.g., Groceries, Freelance"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label for="cat-type" class="form-label fw-semibold small">Type <span class="text-danger">*</span></label>
                            <select name="type" id="cat-type" class="form-select" required>
                                <option value="expense">Expense</option>
                                <option value="income">Income</option>
                            </select>
                            <div id="cat-type-locked-note" class="form-text text-warning d-none">
                                <i class="bi bi-lock me-1"></i>Type cannot be changed because this category has existing transactions.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="cat-icon" class="form-label fw-semibold small">Icon</label>
                            <div class="d-flex align-items-center gap-2">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-light border flex-shrink-0"
                                      style="width: 38px; height: 38px;">
                                    <i id="cat-icon-preview" class="bi bi-tag fs-5" style="color: #3b82f6;"></i>
                                </span>
                                <select name="icon" id="cat-icon" class="form-select">
                                    @foreach ($iconOptions as $iconClass => $iconLabel)
                                        <option value="{{ $iconClass }}">{{ $iconLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="cat-color" class="form-label fw-semibold small">Color</label>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <input type="color"
                                       name="color"
                                       id="cat-color"
                                       class="form-control form-control-color"
                                       value="#3b82f6"
                                       title="Choose category color">
                                <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="Color presets">
                                    @foreach ($colorSwatches as $swatch)
                                        <button type="button"
                                                class="btn btn-sm p-0 rounded-circle border cat-color-swatch"
                                                data-color="{{ $swatch }}"
                                                title="{{ $swatch }}"
                                                aria-label="Select color {{ $swatch }}"
                                                style="width: 24px; height: 24px; background-color: {{ $swatch }};"></button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="mb-0">
                            <input type="hidden" name="is_active" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input"
                                       type="checkbox"
                                       role="switch"
                                       name="is_active"
                                       id="cat-is-active"
                                       value="1"
                                       checked>
                                <label class="form-check-label fw-semibold small" for="cat-is-active">
                                    Active (available in transaction dropdowns)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="cat-submit-btn" class="btn btn-primary">Save Category</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Category Confirmation Modal -->
    <div class="modal fade" id="deleteCategoryModal" tabindex="-1" aria-labelledby="deleteCategoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="" id="delete-category-form">
                    @csrf
                    @method('DELETE')

                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold text-danger" id="deleteCategoryModalLabel">Delete Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <p class="small text-muted mb-2">Are you sure you want to delete this custom category?</p>
                        <div class="small fw-semibold text-dark bg-light border rounded p-2 mb-0" id="delete-category-summary"></div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="delete-cat-submit-btn" class="btn btn-sm btn-danger">Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
