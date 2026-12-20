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

/**
 * Indonesian Rupiah Amount Parsing & Formatting Helpers
 * Canonical display format: dot (.) thousand separator, comma (,) decimal separator (max 2 decimals).
 */
const MAX_AMOUNT_CENTS = 999999999999999n; // 9.999.999.999.999,99

function formatIndonesianInteger(digits) {
    const clean = digits.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    if (clean === '') return '';
    return clean.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function parseAmountToParts(raw) {
    if (raw === null || raw === undefined) return null;
    const text = String(raw).trim();
    if (text === '') return { empty: true, intDigits: '', decDigits: '', hasComma: false };

    const stripped = text
        .replace(/^(?:rp\.?|idr)\s*/i, '')
        .replace(/[\s\u00A0]+/g, '');

    if (!/^[0-9.,]+$/.test(stripped)) return null;

    const hasDot = stripped.includes('.');
    const hasComma = stripped.includes(',');
    let intDigits = '';
    let decDigits = '';
    let keepComma = false;

    if (hasDot && hasComma) {
        const lastDot = stripped.lastIndexOf('.');
        const lastComma = stripped.lastIndexOf(',');
        if (lastComma > lastDot) {
            if (!/^\d{1,3}(\.\d{3})+,\d{0,2}$/.test(stripped)) return null;
            [intDigits, decDigits] = stripped.split(',');
            intDigits = intDigits.replace(/\./g, '');
            keepComma = true;
        } else {
            if (!/^\d{1,3}(,\d{3})+\.\d{0,2}$/.test(stripped)) return null;
            [intDigits, decDigits] = stripped.split('.');
            intDigits = intDigits.replace(/,/g, '');
            keepComma = decDigits.length > 0;
        }
    } else if (hasDot) {
        const dotCount = (stripped.match(/\./g) || []).length;
        if (dotCount > 1) {
            if (!/^\d{1,3}(\.\d{3})+$/.test(stripped)) return null;
            intDigits = stripped.replace(/\./g, '');
        } else if (/^\d{1,3}\.\d{3}$/.test(stripped)) {
            intDigits = stripped.replace(/\./g, '');
        } else if (/^\d+\.\d{1,2}$/.test(stripped)) {
            [intDigits, decDigits] = stripped.split('.');
            keepComma = true;
        } else {
            return null;
        }
    } else if (hasComma) {
        const commaCount = (stripped.match(/,/g) || []).length;
        if (commaCount > 1) {
            if (!/^\d{1,3}(,\d{3})+$/.test(stripped)) return null;
            intDigits = stripped.replace(/,/g, '');
        } else if (/^\d+,\d{0,2}$/.test(stripped)) {
            [intDigits, decDigits] = stripped.split(',');
            keepComma = true;
        } else if (/^\d{1,3},\d{3}$/.test(stripped)) {
            intDigits = stripped.replace(/,/g, '');
        } else {
            return null;
        }
    } else {
        intDigits = stripped;
    }

    intDigits = intDigits.replace(/^0+(?=\d)/, '');
    if (intDigits === '' && keepComma) intDigits = '0';
    if (intDigits.length > 13) return null;

    decDigits = decDigits.slice(0, 2);
    return { empty: false, intDigits, decDigits, hasComma: keepComma };
}

function partsToDisplay(parts) {
    if (!parts || parts.empty) return '';
    const formattedInt = formatIndonesianInteger(parts.intDigits || '0');
    return parts.hasComma ? `${formattedInt},${parts.decDigits}` : formattedInt;
}

function partsToCents(parts) {
    if (!parts || parts.empty) return 0n;
    const intPart = BigInt(parts.intDigits || '0');
    const decPadded = (parts.decDigits || '').padEnd(2, '0').slice(0, 2);
    return (intPart * 100n) + BigInt(decPadded);
}

function centsToDisplay(cents) {
    const clamped = cents > MAX_AMOUNT_CENTS ? MAX_AMOUNT_CENTS : cents;
    if (clamped <= 0n) return '';
    const intPart = (clamped / 100n).toString();
    const decPart = (clamped % 100n).toString().padStart(2, '0');
    const formattedInt = formatIndonesianInteger(intPart);
    return decPart === '00' ? formattedInt : `${formattedInt},${decPart.replace(/0$/, '')}`;
}

function formatLiveTypedAmount(value) {
    let clean = String(value || '').replace(/[^0-9,]/g, '');
    if (clean === '') return '';

    const commaIdx = clean.indexOf(',');
    let rawInt = clean;
    let rawDec = '';
    let hasComma = false;

    if (commaIdx !== -1) {
        hasComma = true;
        rawInt = clean.slice(0, commaIdx);
        rawDec = clean.slice(commaIdx + 1).replace(/,/g, '').slice(0, 2);
    }

    rawInt = rawInt.replace(/^0+(?=\d)/, '');
    if (rawInt === '' && hasComma) rawInt = '0';
    if (rawInt.length > 13) rawInt = rawInt.slice(0, 13);

    const formattedInt = formatIndonesianInteger(rawInt);
    return hasComma ? `${formattedInt},${rawDec}` : formattedInt;
}

function countMeaningfulCharsBefore(text, pos) {
    let count = 0;
    for (let i = 0; i < Math.min(pos, text.length); i++) {
        if (/[0-9,]/.test(text[i])) count++;
    }
    return count;
}

function findCaretPosition(formatted, meaningfulCount) {
    if (meaningfulCount <= 0) return 0;
    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        if (/[0-9,]/.test(formatted[i])) {
            seen++;
            if (seen === meaningfulCount) return i + 1;
        }
    }
    return formatted.length;
}

function initAmountInput(amountInput, txModal) {
    if (!amountInput) return null;

    const clearBtn = txModal.querySelector('[data-tx-amount-clear]');
    const previewEl = txModal.querySelector('[data-tx-amount-preview]');
    const clientErrorEl = document.getElementById('txAmountClientError');
    const quickAddBtns = txModal.querySelectorAll('[data-tx-amount-add]');
    const defaultHint = 'Use comma (,) for decimals, e.g. 1.250.000,50';

    const setClientError = (message) => {
        if (!clientErrorEl) return;
        if (message) {
            clientErrorEl.textContent = message;
            clientErrorEl.classList.remove('d-none');
            amountInput.classList.add('is-invalid');
            amountInput.setAttribute('aria-invalid', 'true');
        } else {
            clientErrorEl.textContent = '';
            clientErrorEl.classList.add('d-none');
        }
    };

    const refreshPreview = () => {
        const raw = amountInput.value;
        const hasValue = raw.trim() !== '';
        if (clearBtn) clearBtn.classList.toggle('d-none', !hasValue);
        if (!previewEl) return;

        if (!hasValue) {
            previewEl.className = 'form-text d-flex align-items-center gap-1 mt-1 text-muted';
            previewEl.textContent = defaultHint;
            return;
        }

        const parts = parseAmountToParts(raw);
        if (!parts) {
            previewEl.className = 'form-text d-flex align-items-center gap-1 mt-1 text-danger';
            previewEl.textContent = 'Invalid number format. Use dots for thousands and comma (,) for decimals.';
            return;
        }

        const cents = partsToCents(parts);
        if (cents <= 0n) {
            previewEl.className = 'form-text d-flex align-items-center gap-1 mt-1 text-danger';
            previewEl.textContent = 'Amount must be greater than Rp 0.';
            return;
        }

        const formattedFull = centsToDisplay(cents);
        previewEl.className = 'form-text d-flex align-items-center gap-1 mt-1 text-emerald fw-medium';
        previewEl.innerHTML = `<i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Will be saved as Rp ${formattedFull}</span>`;
    };

    const applyFormattedValue = (raw) => {
        const parts = parseAmountToParts(raw);
        amountInput.value = parts ? partsToDisplay(parts) : String(raw || '');
        setClientError('');
        refreshPreview();
    };

    // Handle Backspace cleanly when cursor sits right after a dot delimiter.
    amountInput.addEventListener('keydown', (event) => {
        if (event.key === 'Backspace' && amountInput.selectionStart === amountInput.selectionEnd) {
            const pos = amountInput.selectionStart || 0;
            if (pos > 0 && amountInput.value[pos - 1] === '.') {
                event.preventDefault();
                const before = amountInput.value.slice(0, Math.max(0, pos - 2));
                const after = amountInput.value.slice(pos);
                const meaningfulBefore = countMeaningfulCharsBefore(before, before.length);
                const formatted = formatLiveTypedAmount(before + after);
                amountInput.value = formatted;
                const nextPos = findCaretPosition(formatted, meaningfulBefore);
                amountInput.setSelectionRange(nextPos, nextPos);
                setClientError('');
                refreshPreview();
            }
        }
    });

    // Live formatting with exact cursor preservation.
    amountInput.addEventListener('input', () => {
        const raw = amountInput.value;
        const caret = amountInput.selectionStart ?? raw.length;
        const meaningfulBefore = countMeaningfulCharsBefore(raw, caret);
        const formatted = formatLiveTypedAmount(raw);

        if (formatted !== raw) {
            amountInput.value = formatted;
            const nextPos = findCaretPosition(formatted, meaningfulBefore);
            amountInput.setSelectionRange(nextPos, nextPos);
        }

        if (clientErrorEl && !clientErrorEl.classList.contains('d-none')) {
            setClientError('');
            amountInput.classList.remove('is-invalid');
            amountInput.removeAttribute('aria-invalid');
        } else {
            amountInput.classList.remove('is-invalid');
            amountInput.removeAttribute('aria-invalid');
        }

        refreshPreview();
    });

    // Smart paste supporting Indonesian (Rp 1.250.000,50), US (1,250,000.50), and plain digits.
    amountInput.addEventListener('paste', (event) => {
        const pasted = event.clipboardData?.getData('text');
        if (typeof pasted !== 'string') return;

        const parts = parseAmountToParts(pasted);
        if (!parts || parts.empty) return;

        event.preventDefault();
        amountInput.value = partsToDisplay(parts);
        amountInput.classList.remove('is-invalid');
        amountInput.removeAttribute('aria-invalid');
        setClientError('');
        refreshPreview();
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            amountInput.value = '';
            amountInput.classList.remove('is-invalid');
            amountInput.removeAttribute('aria-invalid');
            setClientError('');
            refreshPreview();
            amountInput.focus();
        });
    }

    quickAddBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const addRupiah = BigInt(btn.getAttribute('data-tx-amount-add') || '0');
            if (addRupiah <= 0n) return;

            const currentParts = parseAmountToParts(amountInput.value);
            const currentCents = currentParts ? partsToCents(currentParts) : 0n;
            const nextCents = currentCents + (addRupiah * 100n);
            amountInput.value = centsToDisplay(nextCents);
            amountInput.classList.remove('is-invalid');
            amountInput.removeAttribute('aria-invalid');
            setClientError('');
            refreshPreview();
            amountInput.focus();
        });
    });

    // Format initial value (e.g. after server validation redirect with old('amount')).
    if (amountInput.value.trim() !== '') {
        const parts = parseAmountToParts(amountInput.value);
        if (parts && !parts.empty) {
            amountInput.value = partsToDisplay(parts);
        }
    }
    refreshPreview();

    return {
        applyFormattedValue,
        reset: () => {
            amountInput.value = '';
            setClientError('');
            refreshPreview();
        },
        validateForSubmit: () => {
            const raw = amountInput.value.trim();
            if (raw === '') {
                setClientError('Please enter a transaction amount.');
                amountInput.focus();
                return false;
            }
            const parts = parseAmountToParts(raw);
            if (!parts) {
                setClientError('Invalid amount format. Use dots for thousands and comma (,) for decimals.');
                amountInput.focus();
                return false;
            }
            const cents = partsToCents(parts);
            if (cents <= 0n) {
                setClientError('Amount must be greater than Rp 0.');
                amountInput.focus();
                return false;
            }
            if (cents > MAX_AMOUNT_CENTS) {
                setClientError('Amount exceeds the maximum allowed value.');
                amountInput.focus();
                return false;
            }
            // Ensure canonical Indonesian display (without trailing comma) before submit.
            amountInput.value = centsToDisplay(cents);
            setClientError('');
            return true;
        },
    };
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
        const amountHelper = initAmountInput(amountInput, txModal);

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

                if (amountHelper) {
                    amountHelper.applyFormattedValue(trigger.getAttribute('data-tx-amount') || '');
                } else if (amountInput) {
                    amountInput.value = trigger.getAttribute('data-tx-amount') || '';
                }
                if (occurredAtInput) occurredAtInput.value = trigger.getAttribute('data-tx-occurred-at') || '';
                if (walletSelect) walletSelect.value = trigger.getAttribute('data-tx-wallet-id') || '';
                if (targetWalletSelect) targetWalletSelect.value = trigger.getAttribute('data-tx-target-wallet-id') || '';
                if (categorySelect) categorySelect.value = trigger.getAttribute('data-tx-category-id') || '';
                if (descriptionInput) descriptionInput.value = trigger.getAttribute('data-tx-description') || '';
            } else {
                if (typeSelect) typeSelect.value = 'expense';
                syncTypeFields('expense');

                if (amountHelper) {
                    amountHelper.reset();
                } else if (amountInput) {
                    amountInput.value = '';
                }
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
            txForm.addEventListener('submit', (event) => {
                if (amountHelper && !amountHelper.validateForSubmit()) {
                    event.preventDefault();
                    submitBtn.disabled = false;
                    return;
                }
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
 * 4. Reports Page Controls (Auto-submit period picker)
 */
function initReportPeriodSelector() {
    const filterForm = document.querySelector('[data-report-filter-form]');
    if (!filterForm) return;

    const autoSubmitInputs = filterForm.querySelectorAll('[data-report-auto-submit]');
    autoSubmitInputs.forEach((input) => {
        input.addEventListener('change', () => {
            if (input.value) {
                filterForm.submit();
            }
        });
    });
}

/**
 * 5. Responsive Chart.js Initializer
 */
function formatRupiahCompact(value) {
    const sign = value < 0 ? '-' : '';
    const abs = Math.abs(value);

    if (abs >= 1000000000) {
        return `${sign}Rp ${(abs / 1000000000).toFixed(abs % 1000000000 === 0 ? 0 : 1)} M`;
    }
    if (abs >= 1000000) {
        return `${sign}Rp ${(abs / 1000000).toFixed(abs % 1000000 === 0 ? 0 : 1)} jt`;
    }
    if (abs >= 1000) {
        return `${sign}Rp ${(abs / 1000).toFixed(0)} rb`;
    }
    return `${sign}Rp ${abs}`;
}

function formatRupiahFull(value) {
    const prefix = value < 0 ? '-Rp ' : 'Rp ';
    return prefix + new Intl.NumberFormat('id-ID').format(Math.abs(value));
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

function buildCashFlowComboChartConfig(labels, fullLabels, incomeData, expenseData, netData, cumulativeData) {
    return {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Income',
                    data: incomeData,
                    backgroundColor: '#059669',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.66,
                    order: 2,
                },
                {
                    type: 'bar',
                    label: 'Expense',
                    data: expenseData,
                    backgroundColor: '#ea7179',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.66,
                    order: 2,
                },
                {
                    type: 'line',
                    label: 'Net Cash Flow',
                    data: netData,
                    borderColor: '#0f172a',
                    backgroundColor: '#0f172a',
                    borderWidth: 2,
                    tension: 0.25,
                    pointRadius: 3.5,
                    pointHoverRadius: 5.5,
                    pointBackgroundColor: '#ffffff',
                    pointBorderWidth: 2,
                    order: 1,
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
                        color: '#475569',
                        font: { family: 'Inter, system-ui, sans-serif', size: 12 },
                    },
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        title: (items) => {
                            const idx = items[0]?.dataIndex ?? 0;
                            return fullLabels[idx] || labels[idx] || '';
                        },
                        label: (ctx) => `${ctx.dataset.label}: ${formatRupiahFull(ctx.parsed.y)}`,
                        afterBody: (items) => {
                            const idx = items[0]?.dataIndex ?? 0;
                            if (typeof cumulativeData[idx] !== 'number') return '';
                            return `\nCumulative Net: ${formatRupiahFull(cumulativeData[idx])}`;
                        },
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
                    grid: {
                        color: (ctx) => (ctx.tick?.value === 0 ? '#cbd5e1' : '#f1f5f9'),
                    },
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

function parseJsonAttr(el, attr) {
    try {
        const parsed = JSON.parse(el.getAttribute(attr) || '[]');
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function initCharts() {
    if (typeof Chart === 'undefined') return;

    const dashboardCanvas = document.getElementById('dashboardCashflowChart');
    if (dashboardCanvas) {
        const labels = parseJsonAttr(dashboardCanvas, 'data-chart-labels');
        const incomeSeries = parseJsonAttr(dashboardCanvas, 'data-chart-income');
        const expenseSeries = parseJsonAttr(dashboardCanvas, 'data-chart-expense');

        new Chart(
            dashboardCanvas,
            buildBarChartConfig(labels, incomeSeries, expenseSeries)
        );
    }

    const reportsCanvas = document.getElementById('reportsOverviewChart');
    if (reportsCanvas) {
        const labels = parseJsonAttr(reportsCanvas, 'data-chart-labels');
        const fullLabels = parseJsonAttr(reportsCanvas, 'data-chart-full-labels');
        const incomeSeries = parseJsonAttr(reportsCanvas, 'data-chart-income');
        const expenseSeries = parseJsonAttr(reportsCanvas, 'data-chart-expense');
        const netSeries = parseJsonAttr(reportsCanvas, 'data-chart-net');
        const cumulativeSeries = parseJsonAttr(reportsCanvas, 'data-chart-cumulative');

        new Chart(
            reportsCanvas,
            buildCashFlowComboChartConfig(labels, fullLabels, incomeSeries, expenseSeries, netSeries, cumulativeSeries)
        );
    }
}
