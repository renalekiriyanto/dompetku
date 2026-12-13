/**
 * Dompetku — Frontend UI Interactions
 * Pure vanilla JavaScript for UI interactions and lightweight backend sync.
 */

document.addEventListener('DOMContentLoaded', () => {
    initBalanceToggle();
    initPasswordToggles();
    initAuthFormSubmitState();
    initModalContext();
    initReportPeriodSelector();
    initCharts();
});

/**
 * 0. Auth Password Visibility Toggle & Submit State
 */
function initPasswordToggles() {
    const toggleButtons = document.querySelectorAll('[data-password-toggle]');
    if (toggleButtons.length === 0) return;

    toggleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('data-target');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isVisible = input.type === 'text';
            const nextVisible = !isVisible;
            input.type = nextVisible ? 'text' : 'password';

            button.setAttribute('aria-pressed', String(nextVisible));
            const labelShow = button.getAttribute('data-label-show') || 'Show password';
            const labelHide = button.getAttribute('data-label-hide') || 'Hide password';
            button.setAttribute('aria-label', nextVisible ? labelHide : labelShow);

            const icon = button.querySelector('i');
            if (icon) {
                icon.className = nextVisible ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    });
}

function initAuthFormSubmitState() {
    const authForms = document.querySelectorAll('[data-auth-form]');
    authForms.forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton && !submitButton.disabled) {
                submitButton.disabled = true;
            }
        });
    });
}

/**
 * 1. Hide / Show Total Balance Toggle (synced with backend user preference)
 */
function initBalanceToggle() {
    const toggleButtons = document.querySelectorAll('[data-balance-toggle]');
    if (toggleButtons.length === 0) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const toggleUrl = toggleButtons[0].getAttribute('data-balance-toggle-url');
    const storageKey = 'dompetku_balance_hidden';
    let isHidden = toggleUrl
        ? toggleButtons[0].getAttribute('aria-pressed') === 'true'
        : localStorage.getItem(storageKey) === 'true';

    const applyVisibilityState = () => {
        const balanceElements = document.querySelectorAll('[data-balance-value]');
        balanceElements.forEach((el) => {
            const original = el.getAttribute('data-balance-value');
            const mask = el.getAttribute('data-balance-mask') || 'Rp ••••••••';
            el.textContent = isHidden ? mask : original;
        });

        toggleButtons.forEach((btn) => {
            btn.setAttribute('aria-pressed', String(isHidden));
            btn.setAttribute('aria-label', isHidden ? 'Show balance' : 'Hide balance');

            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }

            const label = btn.querySelector('[data-balance-toggle-label]');
            if (label) {
                label.textContent = isHidden ? 'Show' : 'Hide';
            }
        });
    };

    applyVisibilityState();

    let isSaving = false;

    toggleButtons.forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (isSaving) return;

            const previousHidden = isHidden;
            isHidden = !isHidden;
            localStorage.setItem(storageKey, String(isHidden));
            applyVisibilityState();

            if (!toggleUrl) return;

            isSaving = true;
            try {
                const response = await fetch(toggleUrl, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ hidden: isHidden }),
                });

                if (!response.ok) {
                    throw new Error('Failed to persist balance visibility.');
                }

                const payload = await response.json();
                if (typeof payload.hidden === 'boolean' && payload.hidden !== isHidden) {
                    isHidden = payload.hidden;
                    localStorage.setItem(storageKey, String(isHidden));
                    applyVisibilityState();
                }
            } catch {
                isHidden = previousHidden;
                localStorage.setItem(storageKey, String(isHidden));
                applyVisibilityState();
            } finally {
                isSaving = false;
            }
        });
    });
}

/**
 * 2. Modal Context Helpers (Wallet, Category, & Transaction CRUD)
 */
function initDeleteConfirmationModal({ modalId, formId, nameSelector, nameAttr, actionAttr, fallbackName }) {
    const modalEl = document.getElementById(modalId);
    if (!modalEl) return;

    const formEl = document.getElementById(formId);
    const submitBtn = formEl?.querySelector('button[type="submit"]');

    modalEl.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        if (!trigger) return;

        const itemName = trigger.getAttribute(nameAttr) || fallbackName;
        const deleteAction = trigger.getAttribute(actionAttr) || '';
        const targetEl = modalEl.querySelector(nameSelector);

        if (targetEl) targetEl.textContent = itemName;
        if (formEl && deleteAction) formEl.setAttribute('action', deleteAction);
        if (submitBtn) submitBtn.disabled = false;
    });

    if (formEl && submitBtn) {
        formEl.addEventListener('submit', () => {
            submitBtn.disabled = true;
        });
    }
}

function initModalContext() {
    const walletModal = document.getElementById('walletModal');
    if (walletModal) {
        const walletForm = document.getElementById('walletForm');
        const methodInput = document.getElementById('walletFormMethod');
        const actionStateInput = document.getElementById('walletFormActionState');
        const modeInput = document.getElementById('walletFormMode');
        const nameInput = document.getElementById('walletName');
        const typeSelect = document.getElementById('walletType');
        const balanceInput = document.getElementById('walletBalance');
        const activeCheckbox = document.getElementById('walletIsActive');
        const submitBtn = walletModal.querySelector('[data-wallet-submit-btn]');
        const storeAction = walletForm?.getAttribute('data-wallet-store-action') || '';

        walletModal.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;

            const mode = trigger.getAttribute('data-wallet-mode') || 'create';
            const title = trigger.getAttribute('data-wallet-modal-title') || 'Add New Wallet';
            const action = trigger.getAttribute('data-wallet-action') || storeAction;
            const titleEl = walletModal.querySelector('.modal-title');

            if (titleEl) titleEl.textContent = title;
            if (walletForm && action) walletForm.setAttribute('action', action);
            if (actionStateInput && action) actionStateInput.value = action;
            if (modeInput) modeInput.value = mode;
            if (methodInput) methodInput.value = mode === 'edit' ? 'PUT' : 'POST';
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = mode === 'edit' ? 'Save Changes' : 'Save Wallet';
            }

            walletModal.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });

            if (mode === 'edit') {
                if (nameInput) nameInput.value = trigger.getAttribute('data-wallet-name') || '';
                if (typeSelect) typeSelect.value = trigger.getAttribute('data-wallet-type') || 'cash';
                if (balanceInput) balanceInput.value = trigger.getAttribute('data-wallet-balance') || '0';
                if (activeCheckbox) activeCheckbox.checked = trigger.getAttribute('data-wallet-active') === '1';
            } else {
                if (nameInput) nameInput.value = '';
                if (typeSelect) typeSelect.value = 'cash';
                if (balanceInput) balanceInput.value = '0';
                if (activeCheckbox) activeCheckbox.checked = true;
            }
        });

        walletModal.addEventListener('shown.bs.modal', () => {
            const firstInvalid = walletModal.querySelector('.is-invalid');
            if (firstInvalid instanceof HTMLElement) {
                firstInvalid.focus();
            } else if (nameInput instanceof HTMLElement) {
                nameInput.focus();
            }
        });

        if (walletForm && submitBtn) {
            walletForm.addEventListener('submit', () => {
                submitBtn.disabled = true;
            });
        }

        if (walletModal.getAttribute('data-open-on-load') === 'true' && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(walletModal).show();
        }
    }

    initDeleteConfirmationModal({
        modalId: 'deleteWalletModal',
        formId: 'deleteWalletForm',
        nameSelector: '[data-delete-wallet-name]',
        nameAttr: 'data-wallet-name',
        actionAttr: 'data-wallet-delete-action',
        fallbackName: 'this wallet',
    });

    const categoryModal = document.getElementById('categoryModal');
    if (categoryModal) {
        const categoryForm = document.getElementById('categoryForm');
        const methodInput = document.getElementById('categoryFormMethod');
        const actionStateInput = document.getElementById('categoryFormActionState');
        const modeInput = document.getElementById('categoryFormMode');
        const typeSelect = categoryModal.querySelector('[data-category-type-select]');
        const nameInput = document.getElementById('catName');
        const noteInput = document.getElementById('catNote');
        const iconRadios = categoryModal.querySelectorAll('input[name="icon"]');
        const submitBtn = categoryModal.querySelector('[data-category-submit-btn]');
        const storeAction = categoryForm?.getAttribute('data-category-store-action') || '';

        const selectIconRadio = (iconValue) => {
            let matched = false;
            iconRadios.forEach((radio) => {
                const isMatch = radio.value === iconValue;
                radio.checked = isMatch;
                if (isMatch) matched = true;
            });
            if (!matched && iconRadios.length > 0) {
                iconRadios[0].checked = true;
            }
        };

        categoryModal.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;

            const mode = trigger.getAttribute('data-category-mode') || 'create';
            const title = trigger.getAttribute('data-category-modal-title') || 'Add Category';
            const action = trigger.getAttribute('data-category-action') || storeAction;
            const catType = trigger.getAttribute('data-category-type') || 'expense';
            const catIcon = trigger.getAttribute('data-category-icon') || 'bi-tag';
            const titleEl = categoryModal.querySelector('.modal-title');

            if (titleEl) titleEl.textContent = title;
            if (categoryForm && action) categoryForm.setAttribute('action', action);
            if (actionStateInput && action) actionStateInput.value = action;
            if (modeInput) modeInput.value = mode;
            if (methodInput) methodInput.value = mode === 'edit' ? 'PUT' : 'POST';
            if (typeSelect) typeSelect.value = catType;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = mode === 'edit' ? 'Save Changes' : 'Save Category';
            }

            categoryModal.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });

            if (mode === 'edit') {
                if (nameInput) nameInput.value = trigger.getAttribute('data-category-name') || '';
                if (noteInput) noteInput.value = trigger.getAttribute('data-category-note') || '';
                selectIconRadio(catIcon);
            } else {
                if (nameInput) nameInput.value = '';
                if (noteInput) noteInput.value = '';
                selectIconRadio(catIcon);
            }
        });

        categoryModal.addEventListener('shown.bs.modal', () => {
            const firstInvalid = categoryModal.querySelector('.is-invalid');
            if (firstInvalid instanceof HTMLElement) {
                firstInvalid.focus();
            } else if (nameInput instanceof HTMLElement) {
                nameInput.focus();
            }
        });

        if (categoryForm && submitBtn) {
            categoryForm.addEventListener('submit', () => {
                submitBtn.disabled = true;
            });
        }

        if (categoryModal.getAttribute('data-open-on-load') === 'true' && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(categoryModal).show();
        }
    }

    initDeleteConfirmationModal({
        modalId: 'deleteCategoryModal',
        formId: 'deleteCategoryForm',
        nameSelector: '[data-delete-category-name]',
        nameAttr: 'data-category-name',
        actionAttr: 'data-category-delete-action',
        fallbackName: 'this category',
    });

    const txModal = document.getElementById('transactionModal');
    if (txModal) {
        const txForm = document.getElementById('transactionForm');
        const methodInput = document.getElementById('txFormMethod');
        const actionStateInput = document.getElementById('txFormActionState');
        const modeInput = document.getElementById('txFormMode');
        const typeSelect = document.getElementById('txType');
        const occurredAtInput = document.getElementById('txOccurredAt');
        const amountInput = document.getElementById('txAmount');
        const walletSelect = document.getElementById('txWallet');
        const walletLabel = document.getElementById('txWalletLabel');
        const categoryGroup = txModal.querySelector('[data-tx-category-group]');
        const categorySelect = document.getElementById('txCategory');
        const targetWalletGroup = txModal.querySelector('[data-tx-target-wallet-group]');
        const targetWalletSelect = document.getElementById('txTargetWallet');
        const descriptionInput = document.getElementById('txDescription');
        const submitBtn = txModal.querySelector('[data-tx-submit-btn]');
        const storeAction = txForm?.getAttribute('data-tx-store-action') || '';

        const syncTypeFields = (typeValue) => {
            const isTransfer = typeValue === 'transfer';

            if (walletLabel) {
                walletLabel.innerHTML = `${isTransfer ? 'From Wallet' : 'Wallet'} <span class="text-danger" aria-hidden="true">*</span>`;
            }

            if (categoryGroup && categorySelect) {
                categoryGroup.classList.toggle('d-none', isTransfer);
                categorySelect.disabled = isTransfer;
                categorySelect.required = !isTransfer;

                if (!isTransfer) {
                    const options = Array.from(categorySelect.options);
                    options.forEach((opt) => {
                        const optType = opt.getAttribute('data-category-type');
                        if (!optType) return;
                        const matches = optType === typeValue;
                        opt.hidden = !matches;
                        opt.disabled = !matches;
                    });

                    const selectedOption = categorySelect.selectedOptions[0];
                    if (selectedOption && selectedOption.disabled) {
                        categorySelect.value = '';
                    }
                }
            }

            if (targetWalletGroup && targetWalletSelect) {
                targetWalletGroup.classList.toggle('d-none', !isTransfer);
                targetWalletSelect.disabled = !isTransfer;
                targetWalletSelect.required = isTransfer;
            }
        };

        if (typeSelect) {
            typeSelect.addEventListener('change', () => {
                syncTypeFields(typeSelect.value);
            });
            syncTypeFields(typeSelect.value);
        }

        txModal.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;

            const mode = trigger.getAttribute('data-tx-mode') || 'create';
            const title = trigger.getAttribute('data-tx-modal-title') || 'Add Transaction';
            const action = trigger.getAttribute('data-tx-action') || storeAction;
            const titleEl = txModal.querySelector('.modal-title');

            if (titleEl) titleEl.textContent = title;
            if (txForm && action) txForm.setAttribute('action', action);
            if (actionStateInput && action) actionStateInput.value = action;
            if (modeInput) modeInput.value = mode;
            if (methodInput) methodInput.value = mode === 'edit' ? 'PUT' : 'POST';
            if (submitBtn) {
                submitBtn.disabled = txForm?.querySelectorAll('#txWallet option').length <= 1;
                submitBtn.textContent = mode === 'edit' ? 'Save Changes' : 'Save Transaction';
            }

            txModal.querySelectorAll('.is-invalid').forEach((el) => {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });

            if (mode === 'edit') {
                const txType = trigger.getAttribute('data-tx-type') || 'expense';
                if (typeSelect) typeSelect.value = txType;
                syncTypeFields(txType);

                if (amountInput) amountInput.value = trigger.getAttribute('data-tx-amount') || '';
                if (occurredAtInput) occurredAtInput.value = trigger.getAttribute('data-tx-occurred-at') || '';
                if (walletSelect) walletSelect.value = trigger.getAttribute('data-tx-wallet-id') || '';
                if (targetWalletSelect) targetWalletSelect.value = trigger.getAttribute('data-tx-target-wallet-id') || '';
                if (categorySelect) categorySelect.value = trigger.getAttribute('data-tx-category-id') || '';
                if (descriptionInput) descriptionInput.value = trigger.getAttribute('data-tx-description') || '';
            } else {
                if (typeSelect) typeSelect.value = 'expense';
                syncTypeFields('expense');

                if (amountInput) amountInput.value = '';
                if (occurredAtInput) occurredAtInput.value = trigger.getAttribute('data-tx-occurred-at') || '';
                if (walletSelect) walletSelect.value = '';
                if (targetWalletSelect) targetWalletSelect.value = '';
                if (categorySelect) categorySelect.value = '';
                if (descriptionInput) descriptionInput.value = '';
            }
        });

        txModal.addEventListener('shown.bs.modal', () => {
            const firstInvalid = txModal.querySelector('.is-invalid');
            if (firstInvalid instanceof HTMLElement) {
                firstInvalid.focus();
            } else if (amountInput instanceof HTMLElement) {
                amountInput.focus();
            }
        });

        if (txForm && submitBtn) {
            txForm.addEventListener('submit', () => {
                submitBtn.disabled = true;
            });
        }

        if (txModal.getAttribute('data-open-on-load') === 'true' && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(txModal).show();
        }
    }

    initDeleteConfirmationModal({
        modalId: 'deleteTransactionModal',
        formId: 'deleteTransactionForm',
        nameSelector: '[data-delete-tx-name]',
        nameAttr: 'data-tx-name',
        actionAttr: 'data-tx-delete-action',
        fallbackName: 'this transaction',
    });
}

/**
 * 4. Reports Page Period Selector
 */
let reportsChartInstance = null;

const REPORT_PERIOD_DATA = {
    weekly: {
        label: 'Last 7 Days (19 Nov – 25 Nov 2026)',
        income: 'Rp 2.500.000',
        expense: 'Rp 1.180.000',
        net: '+ Rp 1.320.000',
        labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        incomeSeries: [0, 1000000, 0, 500000, 1000000, 0, 0],
        expenseSeries: [120000, 185000, 95000, 210000, 260000, 190000, 120000],
    },
    monthly: {
        label: 'November 2026',
        income: 'Rp 12.500.000',
        expense: 'Rp 6.420.000',
        net: '+ Rp 6.080.000',
        labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
        incomeSeries: [11500000, 0, 1000000, 0],
        expenseSeries: [1850000, 1420000, 1680000, 1470000],
    },
    yearly: {
        label: 'Full Year 2026',
        income: 'Rp 142.800.000',
        expense: 'Rp 79.450.000',
        net: '+ Rp 63.350.000',
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        incomeSeries: [11.5, 11.5, 12.2, 11.8, 12.5, 13.0, 11.5, 12.0, 11.9, 12.4, 12.5, 0].map((v) => v * 1000000),
        expenseSeries: [6.8, 6.4, 7.1, 6.9, 7.5, 6.6, 6.9, 7.2, 6.7, 6.9, 6.42, 0].map((v) => v * 1000000),
    },
    custom: {
        label: 'Custom Range Preview',
        income: 'Rp 24.900.000',
        expense: 'Rp 13.350.000',
        net: '+ Rp 11.550.000',
        labels: ['Oct W1', 'Oct W2', 'Oct W3', 'Oct W4', 'Nov W1', 'Nov W2', 'Nov W3', 'Nov W4'],
        incomeSeries: [11500000, 400000, 500000, 0, 11500000, 0, 1000000, 0],
        expenseSeries: [1750000, 1600000, 1850000, 1730000, 1850000, 1420000, 1680000, 1470000],
    },
};

function initReportPeriodSelector() {
    const periodRoot = document.querySelector('[data-report-period-root]');
    if (!periodRoot) return;

    const buttons = periodRoot.querySelectorAll('[data-period-btn]');
    const customFields = document.getElementById('customPeriodFields');
    const activePeriodLabel = document.getElementById('activePeriodLabel');
    const incomeEl = document.querySelector('[data-report-income]');
    const expenseEl = document.querySelector('[data-report-expense]');
    const netEl = document.querySelector('[data-report-net]');

    const updatePeriodUI = (periodKey) => {
        const data = REPORT_PERIOD_DATA[periodKey] || REPORT_PERIOD_DATA.monthly;

        buttons.forEach((btn) => {
            btn.classList.toggle('active', btn.getAttribute('data-period-btn') === periodKey);
        });

        if (customFields) {
            customFields.classList.toggle('d-none', periodKey !== 'custom');
        }

        if (activePeriodLabel) activePeriodLabel.textContent = data.label;
        if (incomeEl) incomeEl.textContent = data.income;
        if (expenseEl) expenseEl.textContent = data.expense;
        if (netEl) netEl.textContent = data.net;

        if (reportsChartInstance) {
            reportsChartInstance.data.labels = data.labels;
            reportsChartInstance.data.datasets[0].data = data.incomeSeries;
            reportsChartInstance.data.datasets[1].data = data.expenseSeries;
            reportsChartInstance.update();
        }
    };

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const periodKey = btn.getAttribute('data-period-btn') || 'monthly';
            updatePeriodUI(periodKey);
        });
    });
}

/**
 * 5. Responsive Chart.js Initializer
 */
function formatRupiahCompact(value) {
    if (value >= 1000000) {
        return `Rp ${(value / 1000000).toFixed(value % 1000000 === 0 ? 0 : 1)} jt`;
    }
    if (value >= 1000) {
        return `Rp ${(value / 1000).toFixed(0)} rb`;
    }
    return `Rp ${value}`;
}

function formatRupiahFull(value) {
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
}

function buildBarChartConfig(labels, incomeData, expenseData) {
    return {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Income',
                    data: incomeData,
                    backgroundColor: '#059669',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.68,
                },
                {
                    label: 'Expense',
                    data: expenseData,
                    backgroundColor: '#cbd5e1',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.68,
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
                        pointStyle: 'circle',
                        boxWidth: 8,
                        color: '#475569',
                        font: { family: 'Inter, system-ui, sans-serif', size: 12 },
                    },
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}: ${formatRupiahFull(ctx.parsed.y)}`,
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        color: '#64748b',
                        font: { size: 11 },
                        autoSkip: true,
                        maxRotation: 45,
                        minRotation: 0,
                    },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: '#f1f5f9' },
                    ticks: {
                        color: '#64748b',
                        font: { size: 11 },
                        callback: (value) => formatRupiahCompact(value),
                    },
                },
            },
        },
    };
}

function initCharts() {
    if (typeof Chart === 'undefined') return;

    const dashboardCanvas = document.getElementById('dashboardCashflowChart');
    if (dashboardCanvas) {
        let labels = [];
        let incomeSeries = [];
        let expenseSeries = [];

        try {
            labels = JSON.parse(dashboardCanvas.getAttribute('data-chart-labels') || '[]');
            incomeSeries = JSON.parse(dashboardCanvas.getAttribute('data-chart-income') || '[]');
            expenseSeries = JSON.parse(dashboardCanvas.getAttribute('data-chart-expense') || '[]');
        } catch {
            labels = [];
            incomeSeries = [];
            expenseSeries = [];
        }

        new Chart(
            dashboardCanvas,
            buildBarChartConfig(labels, incomeSeries, expenseSeries)
        );
    }

    const reportsCanvas = document.getElementById('reportsOverviewChart');
    if (reportsCanvas) {
        const initial = REPORT_PERIOD_DATA.monthly;
        reportsChartInstance = new Chart(
            reportsCanvas,
            buildBarChartConfig(initial.labels, initial.incomeSeries, initial.expenseSeries)
        );
    }
}
