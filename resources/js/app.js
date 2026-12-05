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

async function copyTextToClipboard(text) {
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
}

function initCopyInvite() {
    const copyBtn = document.getElementById('copy-invite-btn');
    if (!copyBtn) {
        return;
    }

    let resetTimer = null;
    const originalHtml = copyBtn.innerHTML;

    copyBtn.addEventListener('click', async () => {
        const codeEl = document.getElementById('family-invite-code') || document.getElementById('invite-code-text');
        const inviteCode = (copyBtn.dataset.inviteCode || (codeEl ? codeEl.textContent : '') || '').trim();

        if (!inviteCode || inviteCode === 'N/A') {
            return;
        }

        try {
            await copyTextToClipboard(inviteCode);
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
    initCategoriesPage();
    initAccountsPage();
    initFamilyPage();
    initReportsPage();
    initProfilePage();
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
    const accountSelect = document.getElementById('tx-account-id');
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

    const selectDefaultAccount = () => {
        if (!accountSelect) {
            return;
        }
        const defaultOption = Array.from(accountSelect.options).find((opt) => opt.dataset.default === '1');
        if (defaultOption) {
            accountSelect.value = defaultOption.value;
        } else {
            const firstAccount = Array.from(accountSelect.options).find((opt) => opt.value !== '');
            accountSelect.value = firstAccount ? firstAccount.value : '';
        }
    };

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
        selectDefaultAccount();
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
        const accountId = triggerBtn.dataset.accountId || '';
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
        if (accountSelect) {
            accountSelect.value = accountId;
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
        selectDefaultAccount();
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

function initCategoriesPage() {
    const categoryModalEl = document.getElementById('categoryModal');
    const categoryForm = document.getElementById('category-form');

    if (!categoryModalEl || !categoryForm) {
        return;
    }

    const addBtn = document.getElementById('add-category-btn');
    const methodInput = document.getElementById('cat-method-input');
    const nameInput = document.getElementById('cat-name');
    const typeSelect = document.getElementById('cat-type');
    const typeHidden = document.getElementById('cat-type-hidden');
    const typeLockedNote = document.getElementById('cat-type-locked-note');
    const iconSelect = document.getElementById('cat-icon');
    const iconPreview = document.getElementById('cat-icon-preview');
    const colorInput = document.getElementById('cat-color');
    const isActiveSwitch = document.getElementById('cat-is-active');
    const modalTitleEl = categoryModalEl.querySelector('#categoryModalLabel, .modal-title');
    const submitBtn = categoryForm.querySelector('button[type="submit"]');
    const defaultSubmitHtml = submitBtn ? submitBtn.innerHTML : '';
    const storeUrl = (addBtn && addBtn.dataset.storeUrl) || categoryForm.getAttribute('action') || '';
    const swatches = Array.from(categoryModalEl.querySelectorAll('.cat-color-swatch'));

    const categoryModal = bootstrap.Modal.getOrCreateInstance(categoryModalEl);

    const syncIconPreview = () => {
        if (!iconPreview) {
            return;
        }
        const selectedIcon = (iconSelect && iconSelect.value) || 'bi-tag';
        const selectedColor = (colorInput && colorInput.value) || '#3b82f6';
        iconPreview.className = `bi ${selectedIcon} fs-5`;
        iconPreview.style.color = selectedColor;
    };

    const syncSwatchSelection = () => {
        const currentColor = ((colorInput && colorInput.value) || '').toLowerCase();
        swatches.forEach((swatch) => {
            const isMatch = (swatch.dataset.color || '').toLowerCase() === currentColor;
            swatch.classList.toggle('ring-2', isMatch);
            swatch.style.outline = isMatch ? '2px solid #0d6efd' : 'none';
            swatch.style.outlineOffset = isMatch ? '2px' : '0';
        });
    };

    const setTypeLocked = (locked, typeValue) => {
        if (typeSelect) {
            typeSelect.value = typeValue;
            typeSelect.disabled = locked;
        }
        if (typeHidden) {
            typeHidden.disabled = !locked;
            typeHidden.value = typeValue;
        }
        if (typeLockedNote) {
            typeLockedNote.classList.toggle('d-none', !locked);
        }
    };

    const clearValidationState = () => {
        categoryForm.querySelectorAll('.is-invalid').forEach((el) => {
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
            categoryForm.setAttribute('action', storeUrl);
        }
        if (methodInput) {
            methodInput.value = 'POST';
        }
        if (modalTitleEl) {
            modalTitleEl.textContent = 'Add Category';
        }
        if (nameInput) {
            nameInput.value = '';
        }
        setTypeLocked(false, 'expense');
        if (iconSelect) {
            iconSelect.value = 'bi-tag';
        }
        if (colorInput) {
            colorInput.value = '#3b82f6';
        }
        if (isActiveSwitch) {
            isActiveSwitch.checked = true;
        }

        syncIconPreview();
        syncSwatchSelection();
    };

    const setEditMode = (triggerBtn) => {
        clearValidationState();
        resetSubmitButton();

        const actionUrl = triggerBtn.dataset.action || '';
        const name = triggerBtn.dataset.name || '';
        const type = triggerBtn.dataset.type || 'expense';
        const icon = triggerBtn.dataset.icon || 'bi-tag';
        const color = triggerBtn.dataset.color || '#3b82f6';
        const isActive = triggerBtn.dataset.isActive !== '0';
        const hasTransactions = triggerBtn.dataset.hasTransactions === '1';

        if (actionUrl) {
            categoryForm.setAttribute('action', actionUrl);
        }
        if (methodInput) {
            methodInput.value = 'PUT';
        }
        if (modalTitleEl) {
            modalTitleEl.textContent = 'Edit Category';
        }
        if (nameInput) {
            nameInput.value = name;
        }
        setTypeLocked(hasTransactions, type);
        if (iconSelect) {
            const hasOption = Array.from(iconSelect.options).some((opt) => opt.value === icon);
            iconSelect.value = hasOption ? icon : 'bi-tag';
        }
        if (colorInput) {
            colorInput.value = /^#[0-9a-fA-F]{6}$/.test(color) ? color : '#3b82f6';
        }
        if (isActiveSwitch) {
            isActiveSwitch.checked = isActive;
        }

        syncIconPreview();
        syncSwatchSelection();
    };

    if (addBtn) {
        addBtn.addEventListener('click', () => {
            setCreateMode();
        });
    }

    if (iconSelect) {
        iconSelect.addEventListener('change', syncIconPreview);
    }

    if (colorInput) {
        colorInput.addEventListener('input', () => {
            syncIconPreview();
            syncSwatchSelection();
        });
        colorInput.addEventListener('change', () => {
            syncIconPreview();
            syncSwatchSelection();
        });
    }

    swatches.forEach((swatch) => {
        swatch.addEventListener('click', () => {
            const swatchColor = swatch.dataset.color;
            if (colorInput && swatchColor) {
                colorInput.value = swatchColor;
                syncIconPreview();
                syncSwatchSelection();
            }
        });
    });

    categoryForm.addEventListener('submit', () => {
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
        }
    });

    categoryModalEl.addEventListener('hidden.bs.modal', () => {
        categoryForm.reset();
        clearValidationState();
        resetSubmitButton();
        setTypeLocked(false, 'expense');
        syncIconPreview();
        syncSwatchSelection();
    });

    const deleteModalEl = document.getElementById('deleteCategoryModal');
    const deleteForm = document.getElementById('delete-category-form');
    const deleteSummaryEl = document.getElementById('delete-category-summary');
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

    document.addEventListener('submit', (event) => {
        const toggleForm = event.target.closest('.toggle-category-form');
        if (toggleForm) {
            const toggleBtn = toggleForm.querySelector('.btn-toggle-category');
            if (toggleBtn) {
                toggleBtn.disabled = true;
            }
        }
    });

    document.addEventListener('click', (event) => {
        const editBtn = event.target.closest('.btn-edit-category');
        if (editBtn) {
            setEditMode(editBtn);
            if (!editBtn.hasAttribute('data-bs-toggle')) {
                categoryModal.show();
            }
            return;
        }

        const deleteBtn = event.target.closest('.btn-delete-category');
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

    syncIconPreview();
    syncSwatchSelection();
}

function initAccountsPage() {
    const accountModalEl = document.getElementById('accountModal');
    const accountForm = document.getElementById('account-form');
    const transferModalEl = document.getElementById('transferModal');
    const transferForm = document.getElementById('transfer-form');
    const deleteModalEl = document.getElementById('deleteAccountModal');
    const deleteForm = document.getElementById('delete-account-form');

    if (!accountModalEl && !transferModalEl && !deleteModalEl) {
        return;
    }

    // Account Add / Edit Modal
    if (accountModalEl && accountForm) {
        const addBtn = document.getElementById('add-account-btn');
        const methodInput = document.getElementById('acc-method-input');
        const nameInput = document.getElementById('acc-name');
        const typeSelect = document.getElementById('acc-type');
        const numberInput = document.getElementById('acc-number');
        const initialBalanceInput = document.getElementById('acc-initial-balance');
        const isDefaultSwitch = document.getElementById('acc-is-default');
        const isActiveSwitch = document.getElementById('acc-is-active');
        const modalTitleEl = accountModalEl.querySelector('#accountModalLabel, .modal-title');
        const submitBtn = accountForm.querySelector('button[type="submit"]');
        const defaultSubmitHtml = submitBtn ? submitBtn.innerHTML : '';
        const storeUrl = (addBtn && addBtn.dataset.storeUrl) || accountForm.getAttribute('action') || '';

        const accountModal = bootstrap.Modal.getOrCreateInstance(accountModalEl);

        const clearAccountValidation = () => {
            accountForm.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
            });
        };

        const resetAccountSubmit = () => {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = defaultSubmitHtml;
            }
        };

        const setCreateMode = () => {
            clearAccountValidation();
            resetAccountSubmit();

            if (storeUrl) {
                accountForm.setAttribute('action', storeUrl);
            }
            if (methodInput) {
                methodInput.value = 'POST';
            }
            if (modalTitleEl) {
                modalTitleEl.textContent = 'Add Account';
            }
            if (nameInput) {
                nameInput.value = '';
            }
            if (typeSelect) {
                typeSelect.value = 'bank';
            }
            if (numberInput) {
                numberInput.value = '';
            }
            if (initialBalanceInput) {
                initialBalanceInput.value = '0.00';
            }
            if (isDefaultSwitch) {
                isDefaultSwitch.checked = false;
            }
            if (isActiveSwitch) {
                isActiveSwitch.checked = true;
            }
        };

        const setEditMode = (triggerBtn) => {
            clearAccountValidation();
            resetAccountSubmit();

            const actionUrl = triggerBtn.dataset.action || '';
            const name = triggerBtn.dataset.name || '';
            const accountType = triggerBtn.dataset.accountType || 'bank';
            const accountNumber = triggerBtn.dataset.accountNumber || '';
            const initialBalance = triggerBtn.dataset.initialBalance || '0.00';
            const isDefault = triggerBtn.dataset.isDefault === '1';
            const isActive = triggerBtn.dataset.isActive !== '0';

            if (actionUrl) {
                accountForm.setAttribute('action', actionUrl);
            }
            if (methodInput) {
                methodInput.value = 'PUT';
            }
            if (modalTitleEl) {
                modalTitleEl.textContent = 'Edit Account';
            }
            if (nameInput) {
                nameInput.value = name;
            }
            if (typeSelect) {
                typeSelect.value = accountType;
            }
            if (numberInput) {
                numberInput.value = accountNumber;
            }
            if (initialBalanceInput) {
                initialBalanceInput.value = initialBalance;
            }
            if (isDefaultSwitch) {
                isDefaultSwitch.checked = isDefault;
            }
            if (isActiveSwitch) {
                isActiveSwitch.checked = isActive;
            }
        };

        if (addBtn) {
            addBtn.addEventListener('click', () => {
                setCreateMode();
            });
        }

        accountForm.addEventListener('submit', () => {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
            }
        });

        accountModalEl.addEventListener('hidden.bs.modal', () => {
            accountForm.reset();
            clearAccountValidation();
            resetAccountSubmit();
        });

        document.addEventListener('click', (event) => {
            const editBtn = event.target.closest('.btn-edit-account');
            if (editBtn) {
                setEditMode(editBtn);
                if (!editBtn.hasAttribute('data-bs-toggle')) {
                    accountModal.show();
                }
            }
        });
    }

    // Transfer Funds Modal
    if (transferModalEl && transferForm) {
        const openTransferBtn = document.getElementById('open-transfer-btn');
        const fromSelect = document.getElementById('transfer-from-account-id');
        const toSelect = document.getElementById('transfer-to-account-id');
        const amountInput = document.getElementById('transfer-amount');
        const dateInput = document.getElementById('transfer-date');
        const descriptionInput = document.getElementById('transfer-description');
        const transferSubmitBtn = document.getElementById('transfer-submit-btn');
        const defaultTransferSubmitHtml = transferSubmitBtn ? transferSubmitBtn.innerHTML : '';
        const transferUrl = (openTransferBtn && openTransferBtn.dataset.transferUrl) || transferForm.getAttribute('action') || '';

        const transferModal = bootstrap.Modal.getOrCreateInstance(transferModalEl);

        const syncTransferOptions = () => {
            if (!fromSelect || !toSelect) {
                return;
            }

            const fromVal = fromSelect.value;
            const toVal = toSelect.value;

            Array.from(toSelect.options).forEach((option) => {
                option.disabled = fromVal !== '' && option.value === fromVal;
            });

            Array.from(fromSelect.options).forEach((option) => {
                option.disabled = toVal !== '' && option.value === toVal;
            });

            if (fromVal !== '' && fromVal === toVal) {
                toSelect.value = '';
                toSelect.classList.add('is-invalid');
            } else {
                toSelect.classList.remove('is-invalid');
            }
        };

        const prepareTransferModal = (preselectedFromId = '') => {
            transferForm.reset();
            transferForm.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
            });

            if (transferUrl) {
                transferForm.setAttribute('action', transferUrl);
            }
            if (transferSubmitBtn) {
                const hasEnoughAccounts = fromSelect && fromSelect.options.length > 2;
                transferSubmitBtn.disabled = !hasEnoughAccounts;
                transferSubmitBtn.innerHTML = defaultTransferSubmitHtml;
            }
            if (dateInput) {
                dateInput.value = getTodayIsoDate();
            }
            if (amountInput) {
                amountInput.value = '';
            }
            if (descriptionInput) {
                descriptionInput.value = '';
            }
            if (fromSelect) {
                fromSelect.value = preselectedFromId;
            }
            if (toSelect) {
                toSelect.value = '';
            }
            syncTransferOptions();
        };

        if (fromSelect) {
            fromSelect.addEventListener('change', syncTransferOptions);
        }
        if (toSelect) {
            toSelect.addEventListener('change', syncTransferOptions);
        }

        if (openTransferBtn) {
            openTransferBtn.addEventListener('click', () => {
                prepareTransferModal('');
            });
        }

        document.addEventListener('click', (event) => {
            const transferBtn = event.target.closest('.btn-transfer-from-account');
            if (transferBtn) {
                const fromId = transferBtn.dataset.fromAccountId || '';
                prepareTransferModal(fromId);
                if (!transferBtn.hasAttribute('data-bs-toggle')) {
                    transferModal.show();
                }
            }
        });

        transferForm.addEventListener('submit', (event) => {
            if (fromSelect && toSelect && fromSelect.value && fromSelect.value === toSelect.value) {
                event.preventDefault();
                toSelect.classList.add('is-invalid');
                return;
            }

            if (transferSubmitBtn) {
                transferSubmitBtn.disabled = true;
                transferSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Transferring...';
            }
        });

        transferModalEl.addEventListener('hidden.bs.modal', () => {
            transferForm.reset();
            transferForm.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
            });
            if (fromSelect) {
                Array.from(fromSelect.options).forEach((opt) => {
                    opt.disabled = false;
                });
            }
            if (toSelect) {
                Array.from(toSelect.options).forEach((opt) => {
                    opt.disabled = false;
                });
            }
            if (transferSubmitBtn) {
                const hasEnoughAccounts = fromSelect && fromSelect.options.length > 2;
                transferSubmitBtn.disabled = !hasEnoughAccounts;
                transferSubmitBtn.innerHTML = defaultTransferSubmitHtml;
            }
        });
    }

    // Delete Account Modal & Toggle Double-Submit Guard
    if (deleteModalEl && deleteForm) {
        const deleteSummaryEl = document.getElementById('delete-account-summary');
        const deleteSubmitBtn = deleteForm.querySelector('button[type="submit"]');
        const defaultDeleteSubmitHtml = deleteSubmitBtn ? deleteSubmitBtn.innerHTML : '';
        const deleteModal = bootstrap.Modal.getOrCreateInstance(deleteModalEl);

        if (deleteSubmitBtn) {
            deleteForm.addEventListener('submit', () => {
                deleteSubmitBtn.disabled = true;
                deleteSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Deleting...';
            });

            deleteModalEl.addEventListener('hidden.bs.modal', () => {
                deleteSubmitBtn.disabled = false;
                deleteSubmitBtn.innerHTML = defaultDeleteSubmitHtml;
            });
        }

        document.addEventListener('click', (event) => {
            const deleteBtn = event.target.closest('.btn-delete-account');
            if (deleteBtn) {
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
    }

    document.addEventListener('submit', (event) => {
        const toggleForm = event.target.closest('.toggle-account-form');
        if (toggleForm) {
            const toggleBtn = toggleForm.querySelector('.btn-toggle-account');
            if (toggleBtn) {
                toggleBtn.disabled = true;
            }
        }
    });
}

function initFamilyPage() {
    const familySettingsCard = document.getElementById('family-settings-card');
    const familyMembersCard = document.getElementById('family-members-card');

    if (!familySettingsCard && !familyMembersCard) {
        return;
    }

    const editFamilyModalEl = document.getElementById('editFamilyModal');
    const editFamilyForm = document.getElementById('edit-family-form');
    if (editFamilyModalEl && editFamilyForm) {
        const familyNameInput = document.getElementById('family-name-input');
        const submitBtn = editFamilyForm.querySelector('button[type="submit"]');
        const defaultSubmitHtml = submitBtn ? submitBtn.innerHTML : '';

        editFamilyForm.addEventListener('submit', () => {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
            }
        });

        editFamilyModalEl.addEventListener('hidden.bs.modal', () => {
            editFamilyForm.reset();
            editFamilyForm.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
            });
            if (familyNameInput && familyNameInput.dataset.defaultName !== undefined) {
                familyNameInput.value = familyNameInput.dataset.defaultName;
            }
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = defaultSubmitHtml;
            }
        });
    }

    const regenerateModalEl = document.getElementById('regenerateInviteModal');
    const regenerateForm = document.getElementById('regenerate-invite-form');
    if (regenerateModalEl && regenerateForm) {
        const submitBtn = regenerateForm.querySelector('button[type="submit"]');
        const defaultSubmitHtml = submitBtn ? submitBtn.innerHTML : '';

        regenerateForm.addEventListener('submit', () => {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Regenerating...';
            }
        });

        regenerateModalEl.addEventListener('hidden.bs.modal', () => {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = defaultSubmitHtml;
            }
        });
    }

    if (familyMembersCard) {
        familyMembersCard.addEventListener('submit', (event) => {
            const actionForm = event.target.closest('.role-toggle-form, .member-toggle-form');
            if (!actionForm) {
                return;
            }
            const submitBtn = actionForm.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Updating...';
            }
        });
    }
}

function initReportsPage() {
    const dataEl = document.getElementById('reports-chart-data');
    if (!dataEl) {
        return;
    }

    let chartData;
    try {
        chartData = JSON.parse(dataEl.textContent || '{}');
    } catch {
        return;
    }

    const trendCanvas = document.getElementById('reportsTrendChart');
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

    const categoryCanvas = document.getElementById('reportsCategoryChart');
    const items = Array.isArray(chartData.categories) ? chartData.categories : [];

    if (categoryCanvas && items.length > 0) {
        const fallbackColors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899'];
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

function initProfilePage() {
    const profileInfoForm = document.getElementById('profile-info-form');
    const profilePasswordForm = document.getElementById('profile-password-form');
    const telegramLinkCodeForm = document.getElementById('telegram-link-code-form');
    const telegramUnlinkForm = document.getElementById('telegram-unlink-form');
    const apiTokenCreateForm = document.getElementById('api-token-create-form');
    const profileTelegramCard = document.getElementById('profile-telegram-card');
    const profileApiTokensCard = document.getElementById('profile-api-tokens-card');

    if (
        !profileInfoForm &&
        !profilePasswordForm &&
        !telegramLinkCodeForm &&
        !telegramUnlinkForm &&
        !apiTokenCreateForm &&
        !profileTelegramCard &&
        !profileApiTokensCard
    ) {
        return;
    }

    const bindSubmitGuard = (form, loadingText) => {
        if (!form) {
            return;
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        form.addEventListener('submit', () => {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${loadingText}`;
            }
        });
    };

    bindSubmitGuard(profileInfoForm, 'Saving...');
    bindSubmitGuard(profilePasswordForm, 'Updating...');
    bindSubmitGuard(telegramLinkCodeForm, 'Generating...');
    bindSubmitGuard(telegramUnlinkForm, 'Unlinking...');
    bindSubmitGuard(apiTokenCreateForm, 'Creating...');

    document.querySelectorAll('.api-token-revoke-form').forEach((form) => {
        bindSubmitGuard(form, 'Revoking...');
    });

    const bindCopyButton = (buttonId, targetInputId) => {
        const btn = document.getElementById(buttonId);
        if (!btn) {
            return;
        }

        let resetTimer = null;
        const originalHtml = btn.innerHTML;

        btn.addEventListener('click', async () => {
            const targetEl = document.getElementById(targetInputId);
            const textToCopy = (btn.dataset.copyText || (targetEl ? targetEl.value || targetEl.textContent : '') || '').trim();

            if (!textToCopy) {
                return;
            }

            try {
                await copyTextToClipboard(textToCopy);
                btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
                if (resetTimer) {
                    clearTimeout(resetTimer);
                }
                resetTimer = setTimeout(() => {
                    btn.innerHTML = originalHtml;
                }, 2000);
            } catch {
                // Ignore clipboard errors gracefully
            }
        });
    };

    bindCopyButton('copy-telegram-link-btn', 'telegram-link-command-input');
    bindCopyButton('copy-api-token-btn', 'plain-api-token-input');

    document.querySelectorAll('.toggle-password-btn[data-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetSelector = btn.dataset.target;
            if (!targetSelector) {
                return;
            }
            const input = targetSelector.startsWith('#')
                ? document.querySelector(targetSelector)
                : document.getElementById(targetSelector);
            if (!input) {
                return;
            }

            const isPassword = input.getAttribute('type') === 'password';
            input.setAttribute('type', isPassword ? 'text' : 'password');

            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye', !isPassword);
                icon.classList.toggle('bi-eye-slash', isPassword);
            }
        });
    });
}
