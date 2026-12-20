@extends('layouts.app')

@section('title', 'Transactions')
@section('page-title', 'Transactions')

@php
    $hasActiveFilters = $filters['type'] !== 'all'
        || $filters['category_id'] !== null
        || $filters['date_from'] !== ''
        || $filters['date_to'] !== ''
        || $filters['search'] !== '';

    $hasFormErrors = $errors->any() && ! $errors->has('transaction');
    $defaultOccurredAt = now()->format('Y-m-d\TH:i');
@endphp

@section('content')
    <x-page-header
        title="Transactions"
        subtitle="Track your income, expenses, and transfers across all wallets."
    >
        <button
            type="button"
            class="btn btn-emerald d-inline-flex align-items-center gap-2"
            data-bs-toggle="modal"
            data-bs-target="#transactionModal"
            data-tx-mode="create"
            data-tx-modal-title="Add Transaction"
            data-tx-action="{{ route('transactions.store') }}"
            data-tx-occurred-at="{{ $defaultOccurredAt }}"
        >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Transaction</span>
        </button>
    </x-page-header>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="status">
            <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ session('status') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($errors->has('transaction'))
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ $errors->first('transaction') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card app-card">
        {{-- Filter Toolbar --}}
        <div class="card-body p-3 p-sm-4 border-bottom">
            <search>
                <form method="GET" action="{{ route('transactions.index') }}" aria-label="Filter transactions">
                    <div class="row g-2 g-sm-3 align-items-end mb-3">
                        <div class="col-12 col-md-6 col-xl-4">
                            <label for="filterSearch" class="form-label small text-muted mb-1">Search</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-muted">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                </span>
                                <input
                                    type="search"
                                    id="filterSearch"
                                    name="q"
                                    value="{{ $filters['search'] }}"
                                    class="form-control border-start-0 ps-0"
                                    placeholder="Description, category, or wallet..."
                                >
                            </div>
                        </div>

                        <div class="col-12 col-md-6 col-xl-3">
                            <label for="filterCategory" class="form-label small text-muted mb-1">Category</label>
                            <select id="filterCategory" name="category_id" class="form-select">
                                <option value="">All Categories</option>
                                @if ($incomeCategories->isNotEmpty())
                                    <optgroup label="Income">
                                        @foreach ($incomeCategories as $category)
                                            <option value="{{ $category->id }}" @selected($filters['category_id'] === $category->id)>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if ($expenseCategories->isNotEmpty())
                                    <optgroup label="Expense">
                                        @foreach ($expenseCategories as $category)
                                            <option value="{{ $category->id }}" @selected($filters['category_id'] === $category->id)>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-5 col-xl-2">
                            <label for="filterDateFrom" class="form-label small text-muted mb-1">From Date</label>
                            <input
                                type="date"
                                id="filterDateFrom"
                                name="date_from"
                                value="{{ $filters['date_from'] }}"
                                class="form-control"
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-md-5 col-xl-2">
                            <label for="filterDateTo" class="form-label small text-muted mb-1">To Date</label>
                            <input
                                type="date"
                                id="filterDateTo"
                                name="date_to"
                                value="{{ $filters['date_to'] }}"
                                class="form-control"
                            >
                        </div>

                        <div class="col-12 col-md-2 col-xl-1 d-flex gap-2">
                            <button type="submit" class="btn btn-emerald flex-fill">Filter</button>
                        </div>
                    </div>

                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                        {{-- Type Filter Pills --}}
                        <div class="d-flex align-items-center gap-2 pills-scroll" role="group" aria-label="Filter by transaction type">
                            <button
                                type="submit"
                                name="type"
                                value=""
                                class="filter-pill {{ $filters['type'] === 'all' ? 'active' : '' }}"
                            >
                                All
                            </button>
                            @foreach ($transactionTypes as $transactionType)
                                <button
                                    type="submit"
                                    name="type"
                                    value="{{ $transactionType->value }}"
                                    class="filter-pill {{ $filters['type'] === $transactionType->value ? 'active' : '' }}"
                                >
                                    {{ $transactionType->label() }}
                                </button>
                            @endforeach
                            @if ($hasActiveFilters)
                                <a href="{{ route('transactions.index') }}" class="btn btn-sm btn-link text-muted text-decoration-none">
                                    Reset
                                </a>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-3 small">
                            <span class="text-emerald fw-medium tabular-nums">
                                + {{ \App\Models\Wallet::formatRupiah($filteredIncome) }}
                            </span>
                            <span class="text-dark fw-medium tabular-nums">
                                - {{ \App\Models\Wallet::formatRupiah($filteredExpense) }}
                            </span>
                            <span class="text-muted">
                                {{ $transactions->total() }} {{ \Illuminate\Support\Str::plural('transaction', $transactions->total()) }}
                            </span>
                        </div>
                    </div>
                </form>
            </search>
        </div>

        @if ($transactions->isEmpty())
            <div class="d-none" data-tx-desktop-wrapper></div>
            <div class="d-none" data-tx-mobile-wrapper></div>

            @if ($hasActiveFilters)
                <x-empty-state
                    icon="bi-search"
                    title="No matching transactions"
                    description="Try adjusting your search keywords, category, date range, or transaction type."
                    action-label="Reset Filters"
                    :action-url="route('transactions.index')"
                />
            @else
                <x-empty-state
                    icon="bi-arrow-left-right"
                    title="No transactions yet"
                    description="Record your first income, expense, or wallet transfer to track your cashflow."
                >
                    <button
                        type="button"
                        class="btn btn-sm btn-emerald"
                        data-bs-toggle="modal"
                        data-bs-target="#transactionModal"
                        data-tx-mode="create"
                        data-tx-modal-title="Add Transaction"
                        data-tx-action="{{ route('transactions.store') }}"
                        data-tx-occurred-at="{{ $defaultOccurredAt }}"
                    >
                        Add Transaction
                    </button>
                </x-empty-state>
            @endif
        @else
            {{-- Desktop Table View --}}
            <div class="d-none d-md-block table-responsive" tabindex="0" role="region" aria-label="Transactions table" data-tx-desktop-wrapper>
                <table class="table table-hover app-table mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-4">Transaction</th>
                            <th scope="col">Category</th>
                            <th scope="col">Wallet</th>
                            <th scope="col">Date</th>
                            <th scope="col">Type</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col" class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $tx)
                            @php
                                $rawAmount = rtrim(rtrim(number_format((float) $tx->amount, 2, '.', ''), '0'), '.');
                                if ($rawAmount === '') {
                                    $rawAmount = '0';
                                }
                                $displayTitle = $tx->displayDescription();
                            @endphp
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="icon-chip {{ $tx->type->chipClass() }} flex-shrink-0">
                                            <i class="bi {{ $tx->displayIcon() }}" aria-hidden="true"></i>
                                        </span>
                                        <span class="fw-medium text-dark">{{ $displayTitle }}</span>
                                    </div>
                                </td>
                                <td class="text-muted small">{{ $tx->displayCategory() }}</td>
                                <td class="text-muted small">{{ $tx->displayWallet() }}</td>
                                <td class="text-muted small">{{ $tx->occurred_at->format('d M Y, H:i') }}</td>
                                <td>
                                    <span class="badge rounded-pill fw-normal {{ $tx->type->badgeClass() }}">
                                        {{ $tx->type->label() }}
                                    </span>
                                </td>
                                <td class="text-end fw-semibold tabular-nums {{ $tx->type->amountClass() }}">
                                    {{ $tx->type->amountPrefix() }}{{ $tx->formattedAmount() }}
                                </td>
                                <td class="text-end pe-4">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-icon-subtle"
                                            aria-label="Edit {{ $displayTitle }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#transactionModal"
                                            data-tx-mode="edit"
                                            data-tx-modal-title="Edit Transaction"
                                            data-tx-action="{{ route('transactions.update', $tx) }}"
                                            data-tx-type="{{ $tx->type->value }}"
                                            data-tx-amount="{{ $rawAmount }}"
                                            data-tx-occurred-at="{{ $tx->occurred_at->format('Y-m-d\TH:i') }}"
                                            data-tx-wallet-id="{{ $tx->wallet_id }}"
                                            data-tx-target-wallet-id="{{ $tx->target_wallet_id }}"
                                            data-tx-category-id="{{ $tx->category_transaction_id }}"
                                            data-tx-description="{{ $tx->description }}"
                                        >
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-icon-subtle text-danger"
                                            aria-label="Delete {{ $displayTitle }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteTransactionModal"
                                            data-tx-name="{{ $displayTitle }}"
                                            data-tx-delete-action="{{ route('transactions.destroy', $tx) }}"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile Card List View (Zero Horizontal Scroll) --}}
            <div class="d-md-none px-3 transaction-list" data-tx-mobile-wrapper>
                @foreach ($transactions as $tx)
                    @php
                        $rawAmount = rtrim(rtrim(number_format((float) $tx->amount, 2, '.', ''), '0'), '.');
                        if ($rawAmount === '') {
                            $rawAmount = '0';
                        }
                        $displayTitle = $tx->displayDescription();
                    @endphp
                    <div class="transaction-item py-2">
                        <x-transaction-item
                            class="py-2"
                            :description="$displayTitle"
                            :category="$tx->displayCategory()"
                            :date="$tx->occurred_at->format('d M Y, H:i')"
                            :wallet="$tx->displayWallet()"
                            :amount="$tx->formattedAmount()"
                            :type="$tx->type->value"
                            :icon="$tx->displayIcon()"
                        />
                        <div class="d-flex gap-2 pb-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-light border flex-fill py-2"
                                aria-label="Edit {{ $displayTitle }}"
                                data-bs-toggle="modal"
                                data-bs-target="#transactionModal"
                                data-tx-mode="edit"
                                data-tx-modal-title="Edit Transaction"
                                data-tx-action="{{ route('transactions.update', $tx) }}"
                                data-tx-type="{{ $tx->type->value }}"
                                data-tx-amount="{{ $rawAmount }}"
                                data-tx-occurred-at="{{ $tx->occurred_at->format('Y-m-d\TH:i') }}"
                                data-tx-wallet-id="{{ $tx->wallet_id }}"
                                data-tx-target-wallet-id="{{ $tx->target_wallet_id }}"
                                data-tx-category-id="{{ $tx->category_transaction_id }}"
                                data-tx-description="{{ $tx->description }}"
                            >
                                <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-light border text-danger flex-fill py-2"
                                aria-label="Delete {{ $displayTitle }}"
                                data-bs-toggle="modal"
                                data-bs-target="#deleteTransactionModal"
                                data-tx-name="{{ $displayTitle }}"
                                data-tx-delete-action="{{ route('transactions.destroy', $tx) }}"
                            >
                                <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($transactions->hasPages())
                <div class="card-footer bg-white border-top px-3 px-sm-4 py-3 d-flex justify-content-center justify-content-md-end">
                    {{ $transactions->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </div>
@endsection

@push('modals')
    {{-- Add / Edit Transaction Modal --}}
    <div
        class="modal fade"
        id="transactionModal"
        tabindex="-1"
        aria-labelledby="transactionModalLabel"
        aria-hidden="true"
        @if ($hasFormErrors) data-open-on-load="true" @endif
    >
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h6 fw-bold" id="transactionModalLabel">
                        {{ old('_tx_mode') === 'edit' ? 'Edit Transaction' : 'Add Transaction' }}
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form
                    id="transactionForm"
                    method="POST"
                    action="{{ old('_tx_action', route('transactions.store')) }}"
                    data-tx-store-action="{{ route('transactions.store') }}"
                    aria-labelledby="transactionModalLabel"
                >
                    @csrf
                    <input type="hidden" name="_method" id="txFormMethod" value="{{ old('_method', 'POST') }}">
                    <input type="hidden" name="_tx_action" id="txFormActionState" value="{{ old('_tx_action', route('transactions.store')) }}">
                    <input type="hidden" name="_tx_mode" id="txFormMode" value="{{ old('_tx_mode', 'create') }}">

                    <div class="modal-body p-3 p-sm-4">
                        @if ($wallets->isEmpty())
                            <div class="alert alert-warning small mb-3" role="alert">
                                You need at least one wallet before recording a transaction.
                                <a href="{{ route('wallets.index') }}" class="alert-link">Add a wallet</a>.
                            </div>
                        @endif

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="txType" class="form-label small fw-medium">
                                    Transaction Type <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="txType"
                                    name="type"
                                    class="form-select @error('type') is-invalid @enderror"
                                    required
                                    @error('type') aria-invalid="true" aria-describedby="txTypeError" @enderror
                                >
                                    @foreach ($transactionTypes as $transactionType)
                                        <option value="{{ $transactionType->value }}" @selected(old('type', 'expense') === $transactionType->value)>
                                            {{ $transactionType->label() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('type')
                                    <div id="txTypeError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="txOccurredAt" class="form-label small fw-medium">
                                    Date &amp; Time <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="datetime-local"
                                    id="txOccurredAt"
                                    name="occurred_at"
                                    class="form-control @error('occurred_at') is-invalid @enderror"
                                    value="{{ old('occurred_at', $defaultOccurredAt) }}"
                                    required
                                    @error('occurred_at') aria-invalid="true" aria-describedby="txOccurredAtError" @enderror
                                >
                                @error('occurred_at')
                                    <div id="txOccurredAtError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="txAmount" class="form-label small fw-medium">
                                Amount (IDR) <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group has-validation">
                                <span class="input-group-text bg-light text-muted fw-semibold">Rp</span>
                                <input
                                    type="text"
                                    id="txAmount"
                                    name="amount"
                                    class="form-control tabular-nums fw-semibold @error('amount') is-invalid @enderror"
                                    value="{{ old('amount') }}"
                                    placeholder="e.g. 50.000"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    maxlength="22"
                                    required
                                    data-tx-amount-input
                                    aria-describedby="{{ $errors->has('amount') ? 'txAmountError ' : '' }}txAmountHelp"
                                    @error('amount') aria-invalid="true" @enderror
                                >
                                <button
                                    type="button"
                                    class="btn btn-light border text-muted d-none"
                                    id="txAmountClearBtn"
                                    data-tx-amount-clear
                                    aria-label="Clear amount"
                                    title="Clear amount"
                                >
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                </button>
                                @error('amount')
                                    <div id="txAmountError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="txAmountClientError" class="invalid-feedback d-none" role="alert"></div>
                            </div>
                            <div id="txAmountHelp" class="form-text d-flex align-items-center gap-1 mt-1" data-tx-amount-preview aria-live="polite">
                                Use comma (,) for decimals, e.g. 1.250.000,50
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2" role="group" aria-label="Quick add amount">
                                @foreach ([10000 => '+10.000', 50000 => '+50.000', 100000 => '+100.000', 500000 => '+500.000'] as $quickValue => $quickLabel)
                                    <button
                                        type="button"
                                        class="btn btn-sm amount-quick-chip"
                                        data-tx-amount-add="{{ $quickValue }}"
                                    >
                                        {{ $quickLabel }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="txWallet" class="form-label small fw-medium" id="txWalletLabel">
                                    Wallet <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="txWallet"
                                    name="wallet_id"
                                    class="form-select @error('wallet_id') is-invalid @enderror"
                                    required
                                    @error('wallet_id') aria-invalid="true" aria-describedby="txWalletError" @enderror
                                >
                                    <option value="">Select wallet</option>
                                    @foreach ($wallets as $wallet)
                                        <option value="{{ $wallet->id }}" @selected((string) old('wallet_id') === (string) $wallet->id)>
                                            {{ $wallet->name }}{{ $wallet->is_active ? '' : ' (Inactive)' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('wallet_id')
                                    <div id="txWalletError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6" data-tx-category-group>
                                <label for="txCategory" class="form-label small fw-medium">
                                    Category <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="txCategory"
                                    name="category_transaction_id"
                                    class="form-select @error('category_transaction_id') is-invalid @enderror"
                                    required
                                    @error('category_transaction_id') aria-invalid="true" aria-describedby="txCategoryError" @enderror
                                >
                                    <option value="">Select category</option>
                                    @foreach ($categories as $category)
                                        <option
                                            value="{{ $category->id }}"
                                            data-category-type="{{ $category->type->value }}"
                                            @selected((string) old('category_transaction_id') === (string) $category->id)
                                        >
                                            {{ $category->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('category_transaction_id')
                                    <div id="txCategoryError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-sm-6 d-none" data-tx-target-wallet-group>
                                <label for="txTargetWallet" class="form-label small fw-medium">
                                    To Wallet <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="txTargetWallet"
                                    name="target_wallet_id"
                                    class="form-select @error('target_wallet_id') is-invalid @enderror"
                                    disabled
                                    @error('target_wallet_id') aria-invalid="true" aria-describedby="txTargetWalletError" @enderror
                                >
                                    <option value="">Select destination wallet</option>
                                    @foreach ($wallets as $wallet)
                                        <option value="{{ $wallet->id }}" @selected((string) old('target_wallet_id') === (string) $wallet->id)>
                                            {{ $wallet->name }}{{ $wallet->is_active ? '' : ' (Inactive)' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('target_wallet_id')
                                    <div id="txTargetWalletError" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-0">
                            <label for="txDescription" class="form-label small fw-medium">Description</label>
                            <input
                                type="text"
                                id="txDescription"
                                name="description"
                                class="form-control @error('description') is-invalid @enderror"
                                value="{{ old('description') }}"
                                placeholder="e.g. Makan siang warteg (optional)"
                                maxlength="500"
                                @error('description') aria-invalid="true" aria-describedby="txDescriptionError" @enderror
                            >
                            @error('description')
                                <div id="txDescriptionError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-emerald" data-tx-submit-btn @disabled($wallets->isEmpty())>
                            {{ old('_tx_mode') === 'edit' ? 'Save Changes' : 'Save Transaction' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Delete Transaction Confirmation Modal --}}
    <div class="modal fade" id="deleteTransactionModal" tabindex="-1" aria-labelledby="deleteTransactionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form id="deleteTransactionForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body p-4 text-center">
                        <span class="icon-chip icon-chip-danger icon-chip-lg mx-auto mb-3">
                            <i class="bi bi-trash fs-4" aria-hidden="true"></i>
                        </span>
                        <h2 class="h6 fw-bold mb-1" id="deleteTransactionModalLabel">Delete Transaction?</h2>
                        <p class="text-muted small mb-4">
                            Deleting <strong data-delete-tx-name>this transaction</strong> will also revert its effect on wallet balance.
                        </p>
                        <div class="d-flex gap-2 justify-content-center">
                            <button type="button" class="btn btn-light border flex-fill" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger flex-fill">Delete</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush
