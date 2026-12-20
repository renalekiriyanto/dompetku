@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@php
    $formattedTotalBalance = \App\Models\Wallet::formatRupiah($totalBalance);
    $formattedMonthlyIncome = \App\Models\Wallet::formatRupiah($monthlyIncome);
    $formattedMonthlyExpense = \App\Models\Wallet::formatRupiah($monthlyExpense);
    $balanceMask = 'Rp ••••••••';
    $expenseRatio = $monthlyIncome > 0
        ? round(($monthlyExpense / $monthlyIncome) * 100)
        : 0;
@endphp

@section('content')
    {{-- A. Greeting Section --}}
    <section class="mb-4" aria-label="Greeting">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div>
                <h1 class="h4 fw-bold text-dark mb-1">Good evening, {{ auth()->user()?->firstName() ?? 'Budi' }}</h1>
                <p class="text-muted small mb-0">Here is a quick overview of your personal finances today.</p>
            </div>
            <div class="text-sm-end">
                <span class="badge bg-white text-dark border fw-medium px-3 py-2 rounded-pill">
                    <i class="bi bi-calendar3 text-emerald me-1"></i>
                    {{ now()->format('l, d F Y') }}
                </span>
            </div>
        </div>
    </section>

    {{-- B. Total Balance Card & C. Income / Expense Summary --}}
    <section class="row g-3 mb-4" aria-label="Balance and cashflow summary">
        <div class="col-12 col-lg-5">
            <div class="card app-card balance-hero-card h-100">
                <div class="card-body p-3 p-sm-4 d-flex flex-column justify-content-between gap-3">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="text-muted small fw-medium">Total Balance</span>
                        <button
                            type="button"
                            class="btn btn-sm btn-light border d-inline-flex align-items-center gap-1 rounded-pill px-2 py-1"
                            data-balance-toggle
                            data-balance-toggle-url="{{ route('wallets.visibility.update') }}"
                            aria-pressed="{{ $isBalanceHidden ? 'true' : 'false' }}"
                            aria-label="{{ $isBalanceHidden ? 'Show balance' : 'Hide balance' }}"
                        >
                            <i class="bi {{ $isBalanceHidden ? 'bi-eye-slash' : 'bi-eye' }}" aria-hidden="true"></i>
                            <span class="small" data-balance-toggle-label>{{ $isBalanceHidden ? 'Show' : 'Hide' }}</span>
                        </button>
                    </div>

                    <div>
                        <div
                            class="balance-hero-amount fw-bold text-dark tabular-nums mb-1"
                            data-balance-value="{{ $formattedTotalBalance }}"
                            data-balance-mask="{{ $balanceMask }}"
                        >
                            {{ $isBalanceHidden ? $balanceMask : $formattedTotalBalance }}
                        </div>
                        <p class="text-muted mb-0" style="font-size: 0.8rem;">
                            <i class="bi bi-check-circle-fill text-emerald me-1" aria-hidden="true"></i>
                            Total balance across {{ $activeWalletsCount }} active {{ \Illuminate\Support\Str::plural('wallet', $activeWalletsCount) }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="row g-3 h-100">
                <div class="col-12 col-sm-6">
                    <x-summary-card
                        title="Total Income"
                        :amount="$formattedMonthlyIncome"
                        icon="bi-arrow-down-left-circle"
                        tone="emerald"
                        :subtitle="$currentMonthLabel"
                    />
                </div>
                <div class="col-12 col-sm-6">
                    <x-summary-card
                        title="Total Expense"
                        :amount="$formattedMonthlyExpense"
                        icon="bi-arrow-up-right-circle"
                        tone="danger"
                        :subtitle="$monthlyIncome > 0 ? $currentMonthLabel . ' • ' . $expenseRatio . '% of income' : $currentMonthLabel"
                    />
                </div>
            </div>
        </div>
    </section>

    {{-- D. Wallet Overview --}}
    <section class="mb-4" aria-label="Wallet overview">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
            <div class="min-w-0">
                <h2 class="h6 fw-bold text-dark mb-0">My Wallets</h2>
                <p class="text-muted mb-0" style="font-size: 0.8rem;">Active cash, bank, and e-wallet balances</p>
            </div>
            <a href="{{ route('wallets.index') }}" class="btn btn-sm btn-link text-emerald text-decoration-none fw-medium px-0 text-nowrap flex-shrink-0">
                See all <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        @if ($wallets->isEmpty())
            <div class="card app-card">
                <div class="card-body">
                    <x-empty-state
                        icon="bi-wallet2"
                        title="No active wallets"
                        description="Add or activate a wallet to track your balances right from the dashboard."
                        action-label="Manage Wallets"
                        :action-url="route('wallets.index')"
                    />
                </div>
            </div>
        @else
            <div class="row g-3">
                @foreach ($wallets as $wallet)
                    <div class="col-12 col-md-6 col-xl-4">
                        <x-wallet-card
                            :wallet-id="$wallet->id"
                            :name="$wallet->name"
                            :type="$wallet->type->label()"
                            :type-value="$wallet->type->value"
                            :balance="$wallet->formattedBalance()"
                            :is-active="$wallet->is_active"
                            :is-balance-hidden="$isBalanceHidden"
                            :icon="$wallet->type->icon()"
                            :accent="$wallet->type->accent()"
                        />
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- E. Recent Transactions & F. Monthly Financial Overview --}}
    <section class="row g-4" aria-label="Transactions and monthly overview">
        {{-- F. Monthly Financial Overview (Chart.js) --}}
        <div class="col-12 col-xl-7 order-2 order-xl-1">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0">Monthly Financial Overview</h2>
                            <p class="text-muted mb-0" style="font-size: 0.8rem;">Income vs expenses over the last 6 months</p>
                        </div>
                        <a href="{{ route('reports.index') }}" class="btn btn-sm btn-light border">
                            Full Report
                        </a>
                    </div>

                    <div class="chart-container">
                        <canvas
                            id="dashboardCashflowChart"
                            aria-label="Monthly income versus expenses chart"
                            role="img"
                            data-chart-labels="{{ json_encode($chartLabels) }}"
                            data-chart-income="{{ json_encode($chartIncomeSeries) }}"
                            data-chart-expense="{{ json_encode($chartExpenseSeries) }}"
                        ></canvas>
                    </div>
                </div>
            </div>
        </div>

        {{-- E. Recent Transactions --}}
        <div class="col-12 col-xl-5 order-1 order-xl-2">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="min-w-0">
                            <h2 class="h6 fw-bold text-dark mb-0">Recent Transactions</h2>
                            <p class="text-muted mb-0" style="font-size: 0.8rem;">Latest activity across wallets</p>
                        </div>
                        <a href="{{ route('transactions.index') }}" class="btn btn-sm btn-link text-emerald text-decoration-none fw-medium px-0 text-nowrap flex-shrink-0">
                            View all <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                        </a>
                    </div>

                    @if ($recentTransactions->isEmpty())
                        <x-empty-state
                            icon="bi-arrow-left-right"
                            title="No transactions yet"
                            description="Record your first income, expense, or transfer."
                            action-label="Add Transaction"
                            :action-url="route('transactions.index')"
                        />
                    @else
                        <div class="transaction-list">
                            @foreach ($recentTransactions as $tx)
                                <x-transaction-item
                                    :description="$tx->displayDescription()"
                                    :category="$tx->displayCategory()"
                                    :date="$tx->occurred_at->format('d M Y')"
                                    :wallet="$tx->displayWallet()"
                                    :amount="$tx->formattedAmount()"
                                    :type="$tx->type->value"
                                    :icon="$tx->displayIcon()"
                                />
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection

@push('vendor-scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js" crossorigin="anonymous"></script>
@endpush
