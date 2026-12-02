import './bootstrap';
import * as bootstrap from 'bootstrap';
import Chart from 'chart.js/auto';

window.bootstrap = bootstrap;

// Attach CSRF token header globally for Axios requests
const csrfMeta = document.querySelector('meta[name="csrf-token"]');
if (csrfMeta && window.axios) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfMeta.getAttribute('content');
}

const SIDEBAR_STORAGE_KEY = 'mt_sidebar_collapsed';
const DESKTOP_BREAKPOINT = 992;

function formatIdr(value) {
    const num = Number(value) || 0;
    return 'Rp ' + num.toLocaleString('id-ID');
}

function initSidebar() {
    const sidebar = document.getElementById('sidebar');
    const toggleBtn = document.getElementById('sidebar-toggle-btn');
    const backdrop = document.getElementById('sidebar-backdrop');

    if (!sidebar || !toggleBtn) {
        return;
    }

    const syncDesktopState = () => {
        if (window.innerWidth >= DESKTOP_BREAKPOINT) {
            sidebar.classList.remove('show');
            if (backdrop) {
                backdrop.classList.remove('show');
            }
            const isCollapsed = localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'true';
            sidebar.classList.toggle('collapsed', isCollapsed);
        } else {
            sidebar.classList.remove('collapsed');
        }
    };

    syncDesktopState();

    toggleBtn.addEventListener('click', () => {
        if (window.innerWidth >= DESKTOP_BREAKPOINT) {
            const willCollapse = !sidebar.classList.contains('collapsed');
            sidebar.classList.toggle('collapsed', willCollapse);
            localStorage.setItem(SIDEBAR_STORAGE_KEY, willCollapse ? 'true' : 'false');
        } else {
            const willShow = !sidebar.classList.contains('show');
            sidebar.classList.toggle('show', willShow);
            if (backdrop) {
                backdrop.classList.toggle('show', willShow);
            }
        }
    });

    if (backdrop) {
        backdrop.addEventListener('click', () => {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
        });
    }

    window.addEventListener('resize', syncDesktopState);
}

function initCopyInvite() {
    const copyBtn = document.getElementById('copy-invite-btn');
    if (!copyBtn) {
        return;
    }

    let resetTimer = null;
    const originalHtml = copyBtn.innerHTML;

    const copyText = async (text) => {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return;
        }
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
    };

    copyBtn.addEventListener('click', async () => {
        const codeEl = document.getElementById('family-invite-code') || document.getElementById('invite-code-text');
        const inviteCode = (copyBtn.dataset.inviteCode || (codeEl ? codeEl.textContent : '') || '').trim();

        if (!inviteCode || inviteCode === 'N/A') {
            return;
        }

        try {
            await copyText(inviteCode);
            copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
            if (resetTimer) {
                clearTimeout(resetTimer);
            }
            resetTimer = setTimeout(() => {
                copyBtn.innerHTML = originalHtml;
            }, 2000);
        } catch {
            // Ignore clipboard errors gracefully
        }
    });
}

function initDashboardCharts() {
    const dataEl = document.getElementById('dashboard-chart-data');
    if (!dataEl) {
        return;
    }

    let chartData;
    try {
        chartData = JSON.parse(dataEl.textContent || '{}');
    } catch {
        return;
    }

    const trendCanvas = document.getElementById('incomeExpenseChart');
    if (trendCanvas && chartData.trend && Array.isArray(chartData.trend.labels)) {
        new Chart(trendCanvas, {
            type: 'bar',
            data: {
                labels: chartData.trend.labels,
                datasets: [
                    {
                        label: 'Income',
                        data: chartData.trend.incomes || [],
                        backgroundColor: 'rgba(16, 185, 129, 0.85)',
                        borderColor: '#10b981',
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 28,
                    },
                    {
                        label: 'Expense',
                        data: chartData.trend.expenses || [],
                        backgroundColor: 'rgba(239, 68, 68, 0.85)',
                        borderColor: '#ef4444',
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 28,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.dataset.label}: ${formatIdr(ctx.parsed.y)}`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: {
                            display: false,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => formatIdr(value),
                        },
                        grid: {
                            color: 'rgba(148, 163, 184, 0.15)',
                        },
                    },
                },
            },
        });
    }

    const categoryCanvas = document.getElementById('categoryDoughnutChart');
    const items = chartData.categories && Array.isArray(chartData.categories.items)
        ? chartData.categories.items
        : [];

    if (categoryCanvas && items.length > 0) {
        const fallbackColors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];
        new Chart(categoryCanvas, {
            type: 'doughnut',
            data: {
                labels: items.map((item) => item.name),
                datasets: [
                    {
                        data: items.map((item) => item.total),
                        backgroundColor: items.map((item, idx) => item.color || fallbackColors[idx % fallbackColors.length]),
                        borderWidth: 2,
                        borderColor: '#ffffff',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const item = items[ctx.dataIndex];
                                const pct = item && item.percentage !== undefined ? ` (${item.percentage}%)` : '';
                                return `${ctx.label}: ${formatIdr(ctx.parsed)}${pct}`;
                            },
                        },
                    },
                },
            },
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // Prevent accidental double-submission on logout form
    const logoutForm = document.getElementById('logout-form');
    const logoutBtn = document.getElementById('logout-btn');

    if (logoutForm && logoutBtn) {
        logoutForm.addEventListener('submit', () => {
            logoutBtn.disabled = true;
        });
    }

    // Auto-submit month filter if inline onchange is not set
    const monthSelect = document.getElementById('month-filter-select');
    const monthForm = document.getElementById('month-filter-form');
    if (monthSelect && monthForm && !monthSelect.hasAttribute('onchange')) {
        monthSelect.addEventListener('change', () => {
            monthForm.submit();
        });
    }

    initSidebar();
    initCopyInvite();
    initDashboardCharts();
    initTransactionsPage();
});

function getTodayIsoDate() {
    const now = new Date();
    const yyyy = now.getFullYear();
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function initTransactionsPage() {
    const transactionModalEl = document.getElementById('transactionModal');
    const transactionForm = document.getElementById('transaction-form');

    if (!transactionModalEl || !transactionForm) {
        return;
    }

    const addBtn = document.getElementById('add-transaction-btn');
    const methodInput = document.getElementById('tx-method-input');
    const typeSelect = document.getElementById('tx-type');
    const categorySelect = document.getElementById('tx-category-id');
    const amountInput = document.getElementById('tx-amount');
    const dateInput = document.getElementById('tx-date');
    const descriptionInput = document.getElementById('tx-description');
    const modalTitleEl = transactionModalEl.querySelector('#transactionModalLabel, .modal-title');
    const submitBtn = transactionForm.querySelector('button[type="submit"]');
    const defaultSubmitHtml = submitBtn ? submitBtn.innerHTML : '';
    const storeUrl = (addBtn && addBtn.dataset.storeUrl) || transactionForm.getAttribute('action') || '';

    const transactionModal = bootstrap.Modal.getOrCreateInstance(transactionModalEl);

    const filterCategoriesByType = (selectedType) => {
        if (!categorySelect) {
            return;
        }

        const options = Array.from(categorySelect.options);
        options.forEach((option) => {
            const optionType = option.dataset.type;
            if (!optionType) {
                option.hidden = false;
                option.disabled = false;
                return;
            }

            const matches = optionType === selectedType;
            option.hidden = !matches;
            option.disabled = !matches;
        });

        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        if (selectedOption && selectedOption.dataset.type && selectedOption.dataset.type !== selectedType) {
            categorySelect.value = '';
        }
    };

    const clearValidationState = () => {
        transactionForm.querySelectorAll('.is-invalid').forEach((el) => {
            el.classList.remove('is-invalid');
        });
    };

    const resetSubmitButton = () => {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = defaultSubmitHtml;
        }
    };

    const setCreateMode = () => {
        clearValidationState();
        resetSubmitButton();

        if (storeUrl) {
            transactionForm.setAttribute('action', storeUrl);
        }
        if (methodInput) {
            methodInput.value = 'POST';
        }
        if (modalTitleEl) {
            modalTitleEl.textContent = 'Add Transaction';
        }
        if (typeSelect) {
            typeSelect.value = 'expense';
            filterCategoriesByType(typeSelect.value);
        }
        if (categorySelect) {
            categorySelect.value = '';
        }
        if (amountInput) {
            amountInput.value = '';
        }
        if (dateInput) {
            dateInput.value = getTodayIsoDate();
        }
        if (descriptionInput) {
            descriptionInput.value = '';
        }
    };

    const setEditMode = (triggerBtn) => {
        clearValidationState();
        resetSubmitButton();

        const actionUrl = triggerBtn.dataset.action || '';
        const type = triggerBtn.dataset.type || 'expense';
        const categoryId = triggerBtn.dataset.categoryId || '';
        const amount = triggerBtn.dataset.amount || '';
        const date = triggerBtn.dataset.date || getTodayIsoDate();
        const description = triggerBtn.dataset.description || '';

        if (actionUrl) {
            transactionForm.setAttribute('action', actionUrl);
        }
        if (methodInput) {
            methodInput.value = 'PUT';
        }
        if (modalTitleEl) {
            modalTitleEl.textContent = 'Edit Transaction';
        }
        if (typeSelect) {
            typeSelect.value = type;
            filterCategoriesByType(type);
        }
        if (categorySelect) {
            categorySelect.value = categoryId;
        }
        if (amountInput) {
            amountInput.value = amount;
        }
        if (dateInput) {
            dateInput.value = date;
        }
        if (descriptionInput) {
            descriptionInput.value = description;
        }
    };

    if (typeSelect) {
        filterCategoriesByType(typeSelect.value || 'expense');
        typeSelect.addEventListener('change', () => {
            filterCategoriesByType(typeSelect.value);
        });
    }

    if (addBtn) {
        addBtn.addEventListener('click', () => {
            setCreateMode();
        });
    }

    transactionForm.addEventListener('submit', () => {
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
        }
    });

    transactionModalEl.addEventListener('hidden.bs.modal', () => {
        transactionForm.reset();
        clearValidationState();
        resetSubmitButton();
        if (typeSelect) {
            filterCategoriesByType(typeSelect.value || 'expense');
        }
    });

    const deleteModalEl = document.getElementById('deleteTransactionModal');
    const deleteForm = document.getElementById('delete-transaction-form');
    const deleteSummaryEl = document.getElementById('delete-transaction-summary');
    const deleteSubmitBtn = deleteForm ? deleteForm.querySelector('button[type="submit"]') : null;
    const defaultDeleteSubmitHtml = deleteSubmitBtn ? deleteSubmitBtn.innerHTML : '';
    const deleteModal = deleteModalEl ? bootstrap.Modal.getOrCreateInstance(deleteModalEl) : null;

    if (deleteForm && deleteSubmitBtn) {
        deleteForm.addEventListener('submit', () => {
            deleteSubmitBtn.disabled = true;
            deleteSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Deleting...';
        });
    }

    if (deleteModalEl && deleteSubmitBtn) {
        deleteModalEl.addEventListener('hidden.bs.modal', () => {
            deleteSubmitBtn.disabled = false;
            deleteSubmitBtn.innerHTML = defaultDeleteSubmitHtml;
        });
    }

    document.addEventListener('click', (event) => {
        const editBtn = event.target.closest('.btn-edit-transaction');
        if (editBtn) {
            setEditMode(editBtn);
            if (!editBtn.hasAttribute('data-bs-toggle')) {
                transactionModal.show();
            }
            return;
        }

        const deleteBtn = event.target.closest('.btn-delete-transaction');
        if (deleteBtn && deleteForm && deleteModal) {
            const actionUrl = deleteBtn.dataset.action || '';
            if (actionUrl) {
                deleteForm.setAttribute('action', actionUrl);
            }
            if (deleteSummaryEl) {
                deleteSummaryEl.textContent = deleteBtn.dataset.summary || '';
            }
            if (!deleteBtn.hasAttribute('data-bs-toggle')) {
                deleteModal.show();
            }
        }
    });

    const params = new URLSearchParams(window.location.search);
    if (params.get('action') === 'create') {
        setCreateMode();
        transactionModal.show();
    }
}
