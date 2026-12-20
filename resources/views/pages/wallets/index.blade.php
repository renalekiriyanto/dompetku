@extends('layouts.app')

@section('title', 'Wallets')
@section('page-title', 'Wallets')

@php
    $formattedTotalBalance = \App\Models\Wallet::formatRupiah($totalActiveBalance);
    $balanceMask = 'Rp ••••••••';
    $hasFormErrors = $errors->any() && ! $errors->has('wallet');
@endphp

@section('content')
    <x-page-header
        title="Wallets"
        subtitle="Manage your cash, bank accounts, and digital wallets."
    >
        <button
            type="button"
            class="btn btn-light border d-inline-flex align-items-center gap-2"
            data-balance-toggle
            data-balance-toggle-url="{{ route('wallets.visibility.update') }}"
            aria-pressed="{{ $isBalanceHidden ? 'true' : 'false' }}"
            aria-label="{{ $isBalanceHidden ? 'Show balance' : 'Hide balance' }}"
        >
            <i class="bi {{ $isBalanceHidden ? 'bi-eye-slash' : 'bi-eye' }}" aria-hidden="true"></i>
            <span data-balance-toggle-label>{{ $isBalanceHidden ? 'Show' : 'Hide' }}</span>
        </button>

        <button
            type="button"
            class="btn btn-emerald d-inline-flex align-items-center gap-2"
            data-bs-toggle="modal"
            data-bs-target="#walletModal"
            data-wallet-mode="create"
            data-wallet-modal-title="Add New Wallet"
            data-wallet-action="{{ route('wallets.store') }}"
        >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Wallet</span>
        </button>
    </x-page-header>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="status">
            <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ session('status') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($errors->has('wallet'))
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ $errors->first('wallet') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Combined Summary Strip --}}
    <div class="card app-card mb-4">
        <div class="card-body p-3 p-sm-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
            <div class="min-w-0">
                <div class="text-muted small mb-1">Combined Active Balance</div>
                <div
                    class="wallet-combined-amount fw-bold text-dark tabular-nums mb-0"
                    data-balance-value="{{ $formattedTotalBalance }}"
                    data-balance-mask="{{ $balanceMask }}"
                >
                    {{ $isBalanceHidden ? $balanceMask : $formattedTotalBalance }}
                </div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="text-sm-end">
                    <div class="text-muted small">Active Wallets</div>
                    <div class="fw-semibold text-dark">
                        {{ $activeWalletsCount }} {{ \Illuminate\Support\Str::plural('account', $activeWalletsCount) }}
                    </div>
                </div>
                <span class="icon-chip icon-chip-emerald">
                    <i class="bi bi-wallet2 fs-5" aria-hidden="true"></i>
                </span>
            </div>
        </div>
    </div>

    {{-- Wallet Cards Grid --}}
    @if ($wallets->isEmpty())
        <div class="card app-card">
            <div class="card-body">
                <x-empty-state
                    icon="bi-wallet2"
                    title="No wallets yet"
                    description="Add your first cash, bank account, or e-wallet to start tracking your balances."
                >
                    <button
                        type="button"
                        class="btn btn-sm btn-emerald d-inline-flex align-items-center gap-2"
                        data-bs-toggle="modal"
                        data-bs-target="#walletModal"
                        data-wallet-mode="create"
                        data-wallet-modal-title="Add New Wallet"
                        data-wallet-action="{{ route('wallets.store') }}"
                    >
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Add Wallet</span>
                    </button>
                </x-empty-state>
            </div>
        </div>
    @else
        <div class="row g-3">
            @foreach ($wallets as $wallet)
                @php
                    $rawNumeric = rtrim(rtrim(number_format((float) $wallet->balance, 2, '.', ''), '0'), '.');
                    if ($rawNumeric === '') {
                        $rawNumeric = '0';
                    }
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <x-wallet-card
                        :wallet-id="$wallet->id"
                        :name="$wallet->name"
                        :type="$wallet->type->label()"
                        :type-value="$wallet->type->value"
                        :balance="$wallet->formattedBalance()"
                        :raw-balance="$rawNumeric"
                        :is-active="$wallet->is_active"
                        :is-balance-hidden="$isBalanceHidden"
                        :icon="$wallet->type->icon()"
                        :accent="$wallet->type->accent()"
                        :show-actions="true"
                    />
                </div>
            @endforeach
        </div>
    @endif
@endsection

@push('modals')
    {{-- Add / Edit Wallet Modal --}}
    <div
        class="modal fade"
        id="walletModal"
        tabindex="-1"
        aria-labelledby="walletModalLabel"
        aria-hidden="true"
        @if ($hasFormErrors) data-open-on-load="true" @endif
    >
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h6 fw-bold" id="walletModalLabel">
                        {{ old('_wallet_mode') === 'edit' ? 'Edit Wallet' : 'Add New Wallet' }}
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form
                    id="walletForm"
                    method="POST"
                    action="{{ old('_wallet_action', route('wallets.store')) }}"
                    data-wallet-store-action="{{ route('wallets.store') }}"
                    aria-labelledby="walletModalLabel"
                >
                    @csrf
                    <input type="hidden" name="_method" id="walletFormMethod" value="{{ old('_method', 'POST') }}">
                    <input type="hidden" name="_wallet_action" id="walletFormActionState" value="{{ old('_wallet_action', route('wallets.store')) }}">
                    <input type="hidden" name="_wallet_mode" id="walletFormMode" value="{{ old('_wallet_mode', 'create') }}">

                    <div class="modal-body p-3 p-sm-4">
                        <div class="mb-3">
                            <label for="walletName" class="form-label small fw-medium">
                                Wallet Name <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="walletName"
                                name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name') }}"
                                placeholder="e.g. Mandiri, GoPay, Cash"
                                maxlength="100"
                                autocomplete="off"
                                required
                                @error('name') aria-invalid="true" aria-describedby="walletNameError" @enderror
                            >
                            @error('name')
                                <div id="walletNameError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="walletType" class="form-label small fw-medium">
                                Wallet Type <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                id="walletType"
                                name="type"
                                class="form-select @error('type') is-invalid @enderror"
                                required
                                @error('type') aria-invalid="true" aria-describedby="walletTypeError" @enderror
                            >
                                @foreach ($walletTypes as $walletType)
                                    <option value="{{ $walletType->value }}" @selected(old('type', 'cash') === $walletType->value)>
                                        {{ $walletType->label() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('type')
                                <div id="walletTypeError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="walletBalance" class="form-label small fw-medium">
                                Balance (IDR) <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="number"
                                id="walletBalance"
                                name="balance"
                                class="form-control @error('balance') is-invalid @enderror"
                                value="{{ old('balance', '0') }}"
                                placeholder="e.g. 1000000"
                                step="0.01"
                                min="0"
                                inputmode="decimal"
                                aria-describedby="walletBalanceHelp @error('balance') walletBalanceError @enderror"
                                required
                                @error('balance') aria-invalid="true" @enderror
                            >
                            <div id="walletBalanceHelp" class="form-text">Enter current balance in Rupiah (0 or higher).</div>
                            @error('balance')
                                <div id="walletBalanceError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="is_active" value="0">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                id="walletIsActive"
                                name="is_active"
                                value="1"
                                @checked((string) old('is_active', '1') === '1')
                            >
                            <label class="form-check-label small" for="walletIsActive">
                                Active wallet (included in dashboard total balance)
                            </label>
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-emerald" data-wallet-submit-btn>
                            {{ old('_wallet_mode') === 'edit' ? 'Save Changes' : 'Save Wallet' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Delete Wallet Confirmation Modal --}}
    <div class="modal fade" id="deleteWalletModal" tabindex="-1" aria-labelledby="deleteWalletModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form id="deleteWalletForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body p-4 text-center">
                        <span class="icon-chip icon-chip-danger icon-chip-lg mx-auto mb-3">
                            <i class="bi bi-trash fs-4" aria-hidden="true"></i>
                        </span>
                        <h2 class="h6 fw-bold mb-1" id="deleteWalletModalLabel">Delete Wallet?</h2>
                        <p class="text-muted small mb-4">
                            Are you sure you want to delete <strong data-delete-wallet-name>this wallet</strong>? This action cannot be undone.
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
