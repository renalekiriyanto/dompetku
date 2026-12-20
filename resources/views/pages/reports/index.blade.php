@extends('layouts.app')

@section('title', 'Reports')
@section('page-title', 'Reports')

@php
    $queryParams = $period['query_params'];
    $pdfDownloadUrl = route('reports.export.pdf', $queryParams);
    $pdfPreviewUrl = route('reports.export.pdf', array_merge($queryParams, ['preview' => 1]));
    $csvDownloadUrl = route('reports.export.csv', $queryParams);
    $transactionsFilteredUrl = route('transactions.index', [
        'date_from' => $period['start_date'],
        'date_to' => $period['end_date'],
    ]);

    $netStatus = $summary['status'];
    $netPrefix = $summary['net'] > 0 ? '+' : '';
    $netColorClass = match ($netStatus) {
        'surplus' => 'text-emerald',
        'deficit' => 'text-danger-soft',
        default => 'text-dark',
    };
    $netChipClass = match ($netStatus) {
        'surplus' => 'icon-chip-emerald',
        'deficit' => 'icon-chip-danger',
        default => 'icon-chip-neutral',
    };
    $netBorderClass = match ($netStatus) {
        'surplus' => 'report-net-surplus',
        'deficit' => 'report-net-deficit',
        default => '',
    };

    $savingsRate = $summary['savings_rate'];
    $savingsLabel = $savingsRate !== null ? number_format((float) $savingsRate, 1).'%' : 'N/A';
    $savingsColorClass = match (true) {
        $savingsRate === null => 'text-muted',
        $savingsRate >= 20 => 'text-emerald',
        $savingsRate >= 0 => 'text-dark',
        default => 'text-danger-soft',
    };
    $savingsSubtitle = match (true) {
        $savingsRate === null => 'No income recorded',
        $savingsRate >= 20 => 'Healthy margin (≥ 20%)',
        $savingsRate >= 0 => 'Below 20% target',
        default => 'Spending exceeds income',
    };

    $expenseRatioText = $summary['expense_ratio'] !== null
        ? $summary['expense_count'].' tx • '.number_format((float) $summary['expense_ratio'], 0).'% of income'
        : $summary['expense_count'].' '.\Illuminate\Support\Str::plural('transaction', $summary['expense_count']);

    $netSubtitle = ucfirst($netStatus);
    if ($summary['previous_income'] > 0 || $summary['previous_expense'] > 0) {
        $diffPrefix = $summary['net_change'] >= 0 ? '+' : '';
        $netSubtitle .= ' • '.$diffPrefix.\App\Models\Wallet::formatRupiah($summary['net_change']).' vs '.$period['comparison_label'];
    }

    $hasComparisonData = $summary['previous_income'] > 0 || $summary['previous_expense'] > 0;
    $previewTransactions = $transactions->take(15);
@endphp

@section('content')
    <x-page-header
        title="Reports"
        subtitle="Analyze cash flow trends, savings rate, and category breakdown."
    >
        <a
            href="{{ $pdfDownloadUrl }}"
            class="btn btn-emerald d-inline-flex align-items-center gap-2"
        >
            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
            <span>Download PDF</span>
        </a>

        <div class="dropdown">
            <button
                class="btn btn-outline-emerald dropdown-toggle d-inline-flex align-items-center gap-2"
                type="button"
                data-bs-toggle="dropdown"
                aria-expanded="false"
            >
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Export</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-sm-end shadow-sm border app-dropdown-menu">
                <li>
                    <a
                        href="{{ $pdfPreviewUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="dropdown-item d-flex align-items-center gap-2"
                    >
                        <i class="bi bi-eye text-emerald" aria-hidden="true"></i>
                        <span>Preview PDF Report</span>
                    </a>
                </li>
                <li>
                    <a
                        href="{{ $pdfDownloadUrl }}"
                        class="dropdown-item d-flex align-items-center gap-2"
                    >
                        <i class="bi bi-filetype-pdf text-danger-soft" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a
                        href="{{ $csvDownloadUrl }}"
                        class="dropdown-item d-flex align-items-center gap-2"
                    >
                        <i class="bi bi-filetype-csv text-muted" aria-hidden="true"></i>
                        <span>Download CSV</span>
                    </a>
                </li>
            </ul>
        </div>
    </x-page-header>

    {{-- Period Selector & Date Range Controls --}}
    <div class="card app-card mb-4">
        <div class="card-body p-3 p-sm-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-2 pills-scroll" role="navigation" aria-label="Report period">
                    @foreach ($periodOptions as $optionKey => $optionLabel)
                        @php
                            $isActive = $period['type'] === $optionKey;
                            $tabParams = ['period' => $optionKey];
                            if ($optionKey === 'custom') {
                                $tabParams['start_date'] = $period['start_date'];
                                $tabParams['end_date'] = $period['end_date'];
                            }
                        @endphp
                        <a
                            href="{{ route('reports.index', $tabParams) }}"
                            class="filter-pill text-decoration-none {{ $isActive ? 'active' : '' }}"
                            @if ($isActive) aria-current="page" @endif
                        >
                            {{ $optionLabel }}
                        </a>
                    @endforeach
                </div>

                <div class="text-muted small">
                    Showing: <strong class="text-dark">{{ $period['label'] }}</strong>
                </div>
            </div>

            <form
                method="GET"
                action="{{ route('reports.index') }}"
                class="mt-3 pt-3 border-top"
                data-report-filter-form
            >
                <input type="hidden" name="period" value="{{ $period['type'] }}">

                @if ($period['type'] === 'custom')
                    <div class="row g-2 g-sm-3 align-items-end">
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <label for="reportStartDate" class="form-label small text-muted mb-1">Start Date</label>
                            <input
                                type="date"
                                id="reportStartDate"
                                name="start_date"
                                value="{{ $period['start_date'] }}"
                                class="form-control"
                                required
                            >
                        </div>
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <label for="reportEndDate" class="form-label small text-muted mb-1">End Date</label>
                            <input
                                type="date"
                                id="reportEndDate"
                                name="end_date"
                                value="{{ $period['end_date'] }}"
                                class="form-control"
                                required
                            >
                        </div>
                        <div class="col-12 col-md-auto">
                            <button type="submit" class="btn btn-emerald w-100 w-sm-auto px-4">Apply</button>
                        </div>
                        <div class="col-12 col-lg-auto ms-lg-auto">
                            <span class="badge bg-light text-muted border fw-normal py-2 px-3">
                                {{ $summary['days_count'] }} {{ \Illuminate\Support\Str::plural('day', $summary['days_count']) }} selected
                            </span>
                        </div>
                    </div>
                @else
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if ($period['prev_query'])
                                <a
                                    href="{{ route('reports.index', $period['prev_query']) }}"
                                    class="btn btn-sm btn-light border"
                                    aria-label="Previous period"
                                    title="Previous period"
                                >
                                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                                </a>
                            @endif

                            @if ($period['type'] === 'daily' || $period['type'] === 'weekly')
                                <label for="reportDateInput" class="visually-hidden">
                                    {{ $period['type'] === 'daily' ? 'Select day' : 'Select date within week' }}
                                </label>
                                <input
                                    type="date"
                                    id="reportDateInput"
                                    name="date"
                                    value="{{ $period['control_value'] }}"
                                    class="form-control form-control-sm w-auto"
                                    data-report-auto-submit
                                >
                            @elseif ($period['type'] === 'monthly')
                                <label for="reportMonthInput" class="visually-hidden">Select month</label>
                                <input
                                    type="month"
                                    id="reportMonthInput"
                                    name="month"
                                    value="{{ $period['control_value'] }}"
                                    class="form-control form-control-sm w-auto"
                                    data-report-auto-submit
                                >
                            @elseif ($period['type'] === 'yearly')
                                <label for="reportYearInput" class="visually-hidden">Select year</label>
                                <select
                                    id="reportYearInput"
                                    name="year"
                                    class="form-select form-select-sm w-auto"
                                    data-report-auto-submit
                                >
                                    @foreach ($yearOptions as $yearOption)
                                        <option value="{{ $yearOption }}" @selected((string) $yearOption === $period['control_value'])>
                                            {{ $yearOption }}
                                        </option>
                                    @endforeach
                                </select>
                            @endif

                            @if ($period['next_query'])
                                <a
                                    href="{{ route('reports.index', $period['next_query']) }}"
                                    class="btn btn-sm btn-light border"
                                    aria-label="Next period"
                                    title="Next period"
                                >
                                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                </a>
                            @endif

                            <button type="submit" class="btn btn-sm btn-light border">Go</button>
                            <a
                                href="{{ route('reports.index', ['period' => $period['type']]) }}"
                                class="btn btn-sm btn-link text-emerald text-decoration-none fw-medium"
                            >
                                {{ match ($period['type']) {
                                    'daily' => 'Today',
                                    'weekly' => 'This Week',
                                    'yearly' => 'This Year',
                                    default => 'This Month',
                                } }}
                            </a>
                        </div>

                        <div class="text-muted small">
                            @if ($hasComparisonData)
                                Compared to <span class="text-dark fw-medium">{{ $period['comparison_label'] }}</span>
                            @else
                                Internal wallet transfers are excluded from cash flow.
                            @endif
                        </div>
                    </div>
                @endif
            </form>
        </div>
    </div>

    {{-- Cash Flow KPI Summary Cards --}}
    <section class="row g-3 mb-4" aria-label="Cash flow summary">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4 d-flex align-items-start justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="text-muted small fw-medium mb-1">Total Income</div>
                        <div class="summary-card-amount fw-bold text-emerald tabular-nums mb-1">
                            {{ \App\Models\Wallet::formatRupiah($summary['income']) }}
                        </div>
                        <div class="text-muted" style="font-size: 0.78rem;">
                            {{ $summary['income_count'] }} {{ \Illuminate\Support\Str::plural('transaction', $summary['income_count']) }}
                            @if ($summary['income_change_pct'] !== null)
                                • <span class="{{ $summary['income_change_pct'] >= 0 ? 'text-emerald' : 'text-danger-soft' }} fw-medium">
                                    {{ $summary['income_change_pct'] >= 0 ? '+' : '' }}{{ number_format($summary['income_change_pct'], 1) }}%
                                </span>
                            @endif
                        </div>
                    </div>
                    <span class="icon-chip icon-chip-emerald flex-shrink-0">
                        <i class="bi bi-arrow-down-left-circle fs-5" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4 d-flex align-items-start justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="text-muted small fw-medium mb-1">Total Expense</div>
                        <div class="summary-card-amount fw-bold text-danger-soft tabular-nums mb-1">
                            {{ \App\Models\Wallet::formatRupiah($summary['expense']) }}
                        </div>
                        <div class="text-muted" style="font-size: 0.78rem;">
                            {{ $expenseRatioText }}
                            @if ($summary['expense_change_pct'] !== null)
                                • <span class="{{ $summary['expense_change_pct'] <= 0 ? 'text-emerald' : 'text-danger-soft' }} fw-medium">
                                    {{ $summary['expense_change_pct'] >= 0 ? '+' : '' }}{{ number_format($summary['expense_change_pct'], 1) }}%
                                </span>
                            @endif
                        </div>
                    </div>
                    <span class="icon-chip icon-chip-danger flex-shrink-0">
                        <i class="bi bi-arrow-up-right-circle fs-5" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card app-card h-100 {{ $netBorderClass }}">
                <div class="card-body p-3 p-sm-4 d-flex align-items-start justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="text-muted small fw-medium mb-1">Net Cash Flow</div>
                        <div class="summary-card-amount fw-bold tabular-nums mb-1 {{ $netColorClass }}">
                            {{ $netPrefix }}{{ \App\Models\Wallet::formatRupiah($summary['net']) }}
                        </div>
                        <div class="text-muted" style="font-size: 0.78rem;">
                            {{ $netSubtitle }}
                        </div>
                    </div>
                    <span class="icon-chip {{ $netChipClass }} flex-shrink-0">
                        <i class="bi bi-activity fs-5" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4 d-flex align-items-start justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="text-muted small fw-medium mb-1">Savings Rate</div>
                        <div class="summary-card-amount fw-bold tabular-nums mb-1 {{ $savingsColorClass }}">
                            {{ $savingsLabel }}
                        </div>
                        <div class="text-muted" style="font-size: 0.78rem;">
                            {{ $savingsSubtitle }}
                        </div>
                    </div>
                    <span class="icon-chip icon-chip-primary flex-shrink-0">
                        <i class="bi bi-piggy-bank fs-5" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>
    </section>

    {{-- Cash Flow Chart + Key Insights --}}
    <section class="row g-4 mb-4" aria-label="Cash flow chart and insights">
        <div class="col-12 col-xl-8">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4 d-flex flex-column">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0">Cash Flow Overview</h2>
                            <p class="text-muted mb-0" style="font-size: 0.8rem;">
                                Income vs Expense bars with Net Cash Flow trend line
                            </p>
                        </div>
                        <span class="badge bg-light text-muted border fw-normal">
                            {{ $period['type_label'] }}
                        </span>
                    </div>

                    <div class="chart-container flex-grow-1">
                        <canvas
                            id="reportsOverviewChart"
                            aria-label="Cash flow overview chart for {{ $period['label'] }}"
                            role="img"
                            data-chart-labels="{{ json_encode($chart['labels']) }}"
                            data-chart-full-labels="{{ json_encode($chart['full_labels']) }}"
                            data-chart-income="{{ json_encode($chart['income']) }}"
                            data-chart-expense="{{ json_encode($chart['expense']) }}"
                            data-chart-net="{{ json_encode($chart['net']) }}"
                            data-chart-cumulative="{{ json_encode($chart['cumulative']) }}"
                        ></canvas>
                    </div>

                    <div class="row g-2 mt-3 pt-3 border-top text-center text-sm-start">
                        <div class="col-6 col-md-3">
                            <div class="text-muted" style="font-size: 0.72rem;">Avg / Day (Expense)</div>
                            <div class="small fw-semibold text-dark tabular-nums">
                                {{ \App\Models\Wallet::formatRupiah($summary['avg_daily_expense']) }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted" style="font-size: 0.72rem;">Peak Inflow</div>
                            <div class="small fw-semibold text-emerald tabular-nums">
                                {{ $summary['highest_inflow_bucket'] ? $summary['highest_inflow_bucket']['label'] : '—' }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted" style="font-size: 0.72rem;">Peak Outflow</div>
                            <div class="small fw-semibold text-danger-soft tabular-nums">
                                {{ $summary['highest_outflow_bucket'] ? $summary['highest_outflow_bucket']['label'] : '—' }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted" style="font-size: 0.72rem;">Transfers (Excluded)</div>
                            <div class="small fw-semibold text-secondary tabular-nums">
                                {{ \App\Models\Wallet::formatRupiah($summary['transfer_total']) }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4">
                    <div class="mb-3">
                        <h2 class="h6 fw-bold text-dark mb-0">Key Insights</h2>
                        <p class="text-muted mb-0" style="font-size: 0.8rem;">Quick takeaways to analyze this period</p>
                    </div>

                    <div class="d-flex flex-column gap-3">
                        @foreach ($insights as $insight)
                            @php
                                $dotClass = match ($insight['tone']) {
                                    'positive' => 'report-insight-dot-positive',
                                    'warning' => 'report-insight-dot-warning',
                                    'info' => 'report-insight-dot-info',
                                    default => 'report-insight-dot-neutral',
                                };
                            @endphp
                            <div class="d-flex align-items-start gap-2 report-insight-item">
                                <span class="report-insight-dot {{ $dotClass }} mt-1 flex-shrink-0" aria-hidden="true"></span>
                                <div class="min-w-0">
                                    <div class="small fw-semibold text-dark">{{ $insight['title'] }}</div>
                                    <p class="text-muted mb-0" style="font-size: 0.8rem; line-height: 1.45;">
                                        {{ $insight['detail'] }}
                                    </p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Top Spending Categories & Income Sources --}}
    <section class="row g-4 mb-4" aria-label="Category breakdowns">
        <div class="col-12 col-lg-6">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0">Top Spending Categories</h2>
                            <p class="text-muted mb-0" style="font-size: 0.8rem;">Highest expense share this period</p>
                        </div>
                        <span class="small text-muted tabular-nums">{{ count($expenseCategories) }} categories</span>
                    </div>

                    @if ($expenseCategories === [])
                        <p class="text-muted small mb-0 py-3">No expense transactions recorded in this period.</p>
                    @else
                        <div class="d-flex flex-column gap-3">
                            @foreach (array_slice($expenseCategories, 0, 6) as $cat)
                                <div>
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                        <span class="small fw-medium text-dark d-inline-flex align-items-center gap-2">
                                            <i class="bi {{ $cat['icon'] }} text-muted" aria-hidden="true"></i>
                                            <span>{{ $cat['name'] }}</span>
                                            <span class="text-muted fw-normal" style="font-size: 0.72rem;">({{ $cat['count'] }})</span>
                                        </span>
                                        <span class="small text-muted tabular-nums">
                                            <strong class="text-dark">{{ $cat['formatted_amount'] }}</strong>
                                            ({{ number_format($cat['percent'], 1) }}%)
                                        </span>
                                    </div>
                                    <div
                                        class="progress progress-thin"
                                        role="progressbar"
                                        aria-valuenow="{{ $cat['percent'] }}"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        aria-label="{{ $cat['name'] }}"
                                    >
                                        <div class="progress-bar progress-bar-expense" style="width: {{ min(100, $cat['percent']) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card app-card h-100">
                <div class="card-body p-3 p-sm-4">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0">Income Sources</h2>
                            <p class="text-muted mb-0" style="font-size: 0.8rem;">Where your inflow came from</p>
                        </div>
                        <span class="small text-muted tabular-nums">{{ count($incomeCategories) }} categories</span>
                    </div>

                    @if ($incomeCategories === [])
                        <p class="text-muted small mb-0 py-3">No income transactions recorded in this period.</p>
                    @else
                        <div class="d-flex flex-column gap-3">
                            @foreach (array_slice($incomeCategories, 0, 6) as $cat)
                                <div>
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                        <span class="small fw-medium text-dark d-inline-flex align-items-center gap-2">
                                            <i class="bi {{ $cat['icon'] }} text-emerald" aria-hidden="true"></i>
                                            <span>{{ $cat['name'] }}</span>
                                            <span class="text-muted fw-normal" style="font-size: 0.72rem;">({{ $cat['count'] }})</span>
                                        </span>
                                        <span class="small text-muted tabular-nums">
                                            <strong class="text-dark">{{ $cat['formatted_amount'] }}</strong>
                                            ({{ number_format($cat['percent'], 1) }}%)
                                        </span>
                                    </div>
                                    <div
                                        class="progress progress-thin"
                                        role="progressbar"
                                        aria-valuenow="{{ $cat['percent'] }}"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        aria-label="{{ $cat['name'] }}"
                                    >
                                        <div class="progress-bar" style="width: {{ min(100, $cat['percent']) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- Cash Flow Breakdown Table --}}
    <section class="card app-card mb-4" aria-label="Cash flow breakdown table">
        <div class="card-body p-3 p-sm-4 pb-2">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Cash Flow Breakdown</h2>
                    <p class="text-muted mb-0" style="font-size: 0.8rem;">
                        Income, expense, net, and cumulative cash flow across {{ $period['label'] }}
                    </p>
                </div>
            </div>
        </div>

        <div class="d-none d-md-block table-responsive" tabindex="0" role="region" aria-label="Period cash flow table">
            <table class="table app-table mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="ps-4">Period</th>
                        <th scope="col" class="text-end">Income</th>
                        <th scope="col" class="text-end">Expense</th>
                        <th scope="col" class="text-end">Net Cash Flow</th>
                        <th scope="col" class="text-end pe-4">Cumulative Net</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($buckets as $bucket)
                        @php
                            $bNet = (float) $bucket['net'];
                            $bCum = (float) $bucket['cumulative_net'];
                            $bNetPrefix = $bNet > 0 ? '+' : '';
                            $bCumPrefix = $bCum > 0 ? '+' : '';
                        @endphp
                        <tr>
                            <td class="ps-4 fw-medium text-dark small text-nowrap">{{ $bucket['full_label'] }}</td>
                            <td class="text-end tabular-nums small {{ $bucket['income'] > 0 ? 'text-emerald' : 'text-muted' }} text-nowrap">
                                {{ \App\Models\Wallet::formatRupiah($bucket['income']) }}
                            </td>
                            <td class="text-end tabular-nums small {{ $bucket['expense'] > 0 ? 'text-dark' : 'text-muted' }} text-nowrap">
                                {{ \App\Models\Wallet::formatRupiah($bucket['expense']) }}
                            </td>
                            <td class="text-end tabular-nums small fw-semibold {{ $bNet > 0 ? 'text-emerald' : ($bNet < 0 ? 'text-danger-soft' : 'text-muted') }} text-nowrap">
                                {{ $bNetPrefix }}{{ \App\Models\Wallet::formatRupiah($bNet) }}
                            </td>
                            <td class="text-end tabular-nums small pe-4 {{ $bCum > 0 ? 'text-emerald' : ($bCum < 0 ? 'text-danger-soft' : 'text-muted') }} text-nowrap">
                                {{ $bCumPrefix }}{{ \App\Models\Wallet::formatRupiah($bCum) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="table-light fw-semibold">
                        <td class="ps-4 small text-dark">Total</td>
                        <td class="text-end tabular-nums small text-emerald text-nowrap">
                            {{ \App\Models\Wallet::formatRupiah($summary['income']) }}
                        </td>
                        <td class="text-end tabular-nums small text-danger-soft text-nowrap">
                            {{ \App\Models\Wallet::formatRupiah($summary['expense']) }}
                        </td>
                        <td class="text-end tabular-nums small {{ $netColorClass }} text-nowrap">
                            {{ $netPrefix }}{{ \App\Models\Wallet::formatRupiah($summary['net']) }}
                        </td>
                        <td class="text-end tabular-nums small pe-4 {{ $netColorClass }} text-nowrap">
                            {{ $netPrefix }}{{ \App\Models\Wallet::formatRupiah($summary['net']) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- Mobile Card List View for Cash Flow Breakdown (Zero Horizontal Scroll) --}}
        <div class="d-md-none px-3 pb-3 d-flex flex-column gap-2">
            @foreach ($buckets as $bucket)
                @php
                    $bNet = (float) $bucket['net'];
                    $bCum = (float) $bucket['cumulative_net'];
                    $bNetPrefix = $bNet > 0 ? '+' : '';
                    $bCumPrefix = $bCum > 0 ? '+' : '';
                @endphp
                <div class="border rounded-3 p-3 bg-white">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                        <span class="small fw-semibold text-dark">{{ $bucket['full_label'] }}</span>
                        <span class="small fw-bold tabular-nums text-nowrap {{ $bNet > 0 ? 'text-emerald' : ($bNet < 0 ? 'text-danger-soft' : 'text-muted') }}">
                            {{ $bNetPrefix }}{{ \App\Models\Wallet::formatRupiah($bNet) }}
                        </span>
                    </div>
                    <div class="row g-2 small">
                        <div class="col-6">
                            <div class="text-muted" style="font-size: 0.7rem;">Income</div>
                            <div class="tabular-nums text-nowrap {{ $bucket['income'] > 0 ? 'text-emerald' : 'text-muted' }}">
                                {{ \App\Models\Wallet::formatRupiah($bucket['income']) }}
                            </div>
                        </div>
                        <div class="col-6 text-end">
                            <div class="text-muted" style="font-size: 0.7rem;">Expense</div>
                            <div class="tabular-nums text-nowrap {{ $bucket['expense'] > 0 ? 'text-dark' : 'text-muted' }}">
                                {{ \App\Models\Wallet::formatRupiah($bucket['expense']) }}
                            </div>
                        </div>
                        <div class="col-12 pt-1 border-top d-flex justify-content-between align-items-center">
                            <span class="text-muted" style="font-size: 0.72rem;">Cumulative Net</span>
                            <span class="tabular-nums fw-medium text-nowrap {{ $bCum > 0 ? 'text-emerald' : ($bCum < 0 ? 'text-danger-soft' : 'text-muted') }}">
                                {{ $bCumPrefix }}{{ \App\Models\Wallet::formatRupiah($bCum) }}
                            </span>
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="rounded-3 p-3 bg-emerald-soft border border-success-subtle">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                    <span class="small fw-bold text-dark">Total</span>
                    <span class="small fw-bold tabular-nums text-nowrap {{ $netColorClass }}">
                        {{ $netPrefix }}{{ \App\Models\Wallet::formatRupiah($summary['net']) }}
                    </span>
                </div>
                <div class="row g-2 small">
                    <div class="col-6">
                        <div class="text-muted" style="font-size: 0.7rem;">Income</div>
                        <div class="fw-semibold tabular-nums text-emerald">
                            {{ \App\Models\Wallet::formatRupiah($summary['income']) }}
                        </div>
                    </div>
                    <div class="col-6 text-end">
                        <div class="text-muted" style="font-size: 0.7rem;">Expense</div>
                        <div class="fw-semibold tabular-nums text-danger-soft">
                            {{ \App\Models\Wallet::formatRupiah($summary['expense']) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Transactions in Period --}}
    <section class="card app-card" aria-label="Transactions in period">
        <div class="card-body p-3 p-sm-4 pb-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h2 class="h6 fw-bold text-dark mb-0">Transactions in Period</h2>
                <p class="text-muted mb-0" style="font-size: 0.8rem;">
                    @if ($transactions->count() > 15)
                        Showing latest 15 of {{ $transactions->count() }} transactions
                    @else
                        {{ $transactions->count() }} {{ \Illuminate\Support\Str::plural('transaction', $transactions->count()) }} recorded
                    @endif
                </p>
            </div>
            <a href="{{ $transactionsFilteredUrl }}" class="btn btn-sm btn-link text-emerald text-decoration-none fw-medium px-0 text-nowrap flex-shrink-0">
                View all in Transactions <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        @if ($transactions->isEmpty())
            <x-empty-state
                icon="bi-bar-chart"
                title="No transactions in this period"
                description="Try selecting another date range or record a new transaction."
                action-label="Add Transaction"
                :action-url="route('transactions.index')"
            />
        @else
            <div class="d-none d-md-block table-responsive">
                <table class="table table-hover app-table mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-4">Transaction</th>
                            <th scope="col">Category</th>
                            <th scope="col">Wallet</th>
                            <th scope="col">Date</th>
                            <th scope="col">Type</th>
                            <th scope="col" class="text-end pe-4">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($previewTransactions as $tx)
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="icon-chip {{ $tx->type->chipClass() }} flex-shrink-0">
                                            <i class="bi {{ $tx->displayIcon() }}" aria-hidden="true"></i>
                                        </span>
                                        <span class="fw-medium text-dark">{{ $tx->displayDescription() }}</span>
                                    </div>
                                </td>
                                <td class="text-muted small">{{ $tx->displayCategory() }}</td>
                                <td class="text-muted small">{{ $tx->displayWallet() }}</td>
                                <td class="text-muted small text-nowrap">{{ $tx->occurred_at->format('d M Y, H:i') }}</td>
                                <td>
                                    <span class="badge rounded-pill fw-normal {{ $tx->type->badgeClass() }}">
                                        {{ $tx->type->label() }}
                                    </span>
                                </td>
                                <td class="text-end pe-4 fw-semibold tabular-nums text-nowrap {{ $tx->type->amountClass() }}">
                                    {{ $tx->type->amountPrefix() }}{{ $tx->formattedAmount() }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-md-none px-3 pb-2 transaction-list">
                @foreach ($previewTransactions as $tx)
                    <x-transaction-item
                        :description="$tx->displayDescription()"
                        :category="$tx->displayCategory()"
                        :date="$tx->occurred_at->format('d M Y, H:i')"
                        :wallet="$tx->displayWallet()"
                        :amount="$tx->formattedAmount()"
                        :type="$tx->type->value"
                        :icon="$tx->displayIcon()"
                    />
                @endforeach
            </div>
        @endif
    </section>
@endsection

@push('vendor-scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js" crossorigin="anonymous"></script>
@endpush
