@props([
    'walletId' => null,
    'name',
    'type',
    'typeValue' => null,
    'balance',
    'rawBalance' => null,
    'isActive' => true,
    'isBalanceHidden' => false,
    'icon' => 'bi-wallet2',
    'accent' => 'emerald', // emerald | primary | info | dark
    'accountHint' => null,
    'showActions' => false,
])

@php
    $chipClass = match ($accent) {
        'primary' => 'icon-chip-primary',
        'info' => 'icon-chip-info',
        'dark' => 'icon-chip-neutral',
        default => 'icon-chip-emerald',
    };

    $maskText = 'Rp ••••••••';
@endphp

<div {{ $attributes->merge(['class' => 'card app-card wallet-card h-100'.($isActive ? '' : ' opacity-75')]) }}>
    <div class="card-body p-3 p-sm-4 d-flex flex-column justify-content-between gap-3">
        <div class="d-flex align-items-start justify-content-between gap-2">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="icon-chip {{ $chipClass }} flex-shrink-0">
                    <i class="bi {{ $icon }} fs-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="fw-semibold text-dark text-truncate">{{ $name }}</span>
                        @unless ($isActive)
                            <span class="badge bg-light text-muted border fw-normal flex-shrink-0">Inactive</span>
                        @endunless
                    </div>
                    <div class="text-muted small">{{ $type }}</div>
                </div>
            </div>

            @if ($showActions)
                <div class="dropdown">
                    <button
                        class="btn btn-sm btn-icon-subtle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="Wallet actions for {{ $name }}"
                    >
                        <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border app-dropdown-menu">
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center gap-2"
                                data-bs-toggle="modal"
                                data-bs-target="#walletModal"
                                data-wallet-mode="edit"
                                data-wallet-modal-title="Edit Wallet — {{ $name }}"
                                data-wallet-action="{{ $walletId ? route('wallets.update', $walletId) : '' }}"
                                data-wallet-id="{{ $walletId }}"
                                data-wallet-name="{{ $name }}"
                                data-wallet-type="{{ $typeValue }}"
                                data-wallet-balance="{{ $rawBalance }}"
                                data-wallet-active="{{ $isActive ? '1' : '0' }}"
                            >
                                <i class="bi bi-pencil text-muted" aria-hidden="true"></i>
                                <span>Edit Wallet</span>
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center gap-2 text-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#deleteWalletModal"
                                data-wallet-name="{{ $name }}"
                                data-wallet-delete-action="{{ $walletId ? route('wallets.destroy', $walletId) : '' }}"
                            >
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                <span>Delete Wallet</span>
                            </button>
                        </li>
                    </ul>
                </div>
            @endif
        </div>

        <div class="pt-2 border-top d-flex flex-wrap align-items-end justify-content-between gap-2">
            <div class="min-w-0">
                <div class="text-muted" style="font-size: 0.72rem;">Current Balance</div>
                <div
                    class="wallet-card-amount fw-bold text-dark tabular-nums"
                    data-balance-value="{{ $balance }}"
                    data-balance-mask="{{ $maskText }}"
                >
                    {{ $isBalanceHidden ? $maskText : $balance }}
                </div>
            </div>
            @if ($accountHint)
                <span class="badge bg-light text-muted border fw-normal flex-shrink-0">{{ $accountHint }}</span>
            @endif
        </div>
    </div>
</div>
