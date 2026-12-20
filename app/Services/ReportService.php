<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ReportService
{
    public const PERIOD_DAILY = 'daily';

    public const PERIOD_WEEKLY = 'weekly';

    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_YEARLY = 'yearly';

    public const PERIOD_CUSTOM = 'custom';

    /**
     * Valid report period modes in display order.
     *
     * @return array<string, string>
     */
    public static function periodOptions(): array
    {
        return [
            self::PERIOD_DAILY => 'Daily',
            self::PERIOD_WEEKLY => 'Weekly',
            self::PERIOD_MONTHLY => 'Monthly',
            self::PERIOD_YEARLY => 'Yearly',
            self::PERIOD_CUSTOM => 'Custom Range',
        ];
    }

    /**
     * Build the full analytical cash flow report payload for a user.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function build(User $user, array $input): array
    {
        $period = $this->resolvePeriod($input);
        $start = $period['start'];
        $end = $period['end'];

        $transactions = $user->transactions()
            ->with([
                'wallet:id,name,type',
                'targetWallet:id,name,type',
                'category:id,name,icon,type',
            ])
            ->whereBetween('occurred_at', [$start, $end])
            ->latestOccurred()
            ->get();

        $previousTotals = $this->fetchCashFlowTotals(
            $user,
            $period['comparison_start'],
            $period['comparison_end']
        );

        $buckets = $this->initializeBuckets($start, $end, $period['granularity']);
        $incomeTotal = 0.0;
        $expenseTotal = 0.0;
        $transferTotal = 0.0;
        $incomeCount = 0;
        $expenseCount = 0;
        $transferCount = 0;

        $expenseCategories = [];
        $incomeCategories = [];

        foreach ($transactions as $tx) {
            $amount = (float) $tx->amount;
            $occurredAt = $tx->occurred_at instanceof CarbonInterface
                ? $tx->occurred_at
                : Carbon::parse($tx->occurred_at);

            if ($tx->type === TransactionType::Transfer) {
                $transferTotal += $amount;
                $transferCount++;

                continue;
            }

            $bucketKey = $this->resolveBucketKey($occurredAt, $start, $period['granularity']);

            if ($tx->type === TransactionType::Income) {
                $incomeTotal += $amount;
                $incomeCount++;

                if (isset($buckets[$bucketKey])) {
                    $buckets[$bucketKey]['income'] += $amount;
                }

                $this->accumulateCategory($incomeCategories, $tx, $amount, 'Uncategorized');
            } elseif ($tx->type === TransactionType::Expense) {
                $expenseTotal += $amount;
                $expenseCount++;

                if (isset($buckets[$bucketKey])) {
                    $buckets[$bucketKey]['expense'] += $amount;
                }

                $this->accumulateCategory($expenseCategories, $tx, $amount, 'Uncategorized');
            }
        }

        // Compute per-bucket net and running cumulative cash flow.
        $runningNet = 0.0;
        $highestInflowBucket = null;
        $highestOutflowBucket = null;

        foreach ($buckets as &$bucket) {
            $bucket['income'] = round($bucket['income'], 2);
            $bucket['expense'] = round($bucket['expense'], 2);
            $bucket['net'] = round($bucket['income'] - $bucket['expense'], 2);
            $runningNet = round($runningNet + $bucket['net'], 2);
            $bucket['cumulative_net'] = $runningNet;

            if ($bucket['income'] > 0 && ($highestInflowBucket === null || $bucket['income'] > $highestInflowBucket['income'])) {
                $highestInflowBucket = $bucket;
            }

            if ($bucket['expense'] > 0 && ($highestOutflowBucket === null || $bucket['expense'] > $highestOutflowBucket['expense'])) {
                $highestOutflowBucket = $bucket;
            }
        }
        unset($bucket);

        $bucketList = array_values($buckets);
        $netCashFlow = round($incomeTotal - $expenseTotal, 2);
        $savingsRate = $incomeTotal > 0 ? round(($netCashFlow / $incomeTotal) * 100, 1) : null;
        $expenseRatio = $incomeTotal > 0 ? round(($expenseTotal / $incomeTotal) * 100, 1) : null;
        $daysCount = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

        $prevIncome = $previousTotals['income'];
        $prevExpense = $previousTotals['expense'];
        $prevNet = round($prevIncome - $prevExpense, 2);

        $summary = [
            'income' => round($incomeTotal, 2),
            'expense' => round($expenseTotal, 2),
            'net' => $netCashFlow,
            'transfer_total' => round($transferTotal, 2),
            'transfer_count' => $transferCount,
            'income_count' => $incomeCount,
            'expense_count' => $expenseCount,
            'total_count' => $transactions->count(),
            'cashflow_count' => $incomeCount + $expenseCount,
            'savings_rate' => $savingsRate,
            'expense_ratio' => $expenseRatio,
            'days_count' => $daysCount,
            'avg_daily_income' => round($incomeTotal / $daysCount, 2),
            'avg_daily_expense' => round($expenseTotal / $daysCount, 2),
            'status' => $netCashFlow > 0.004 ? 'surplus' : ($netCashFlow < -0.004 ? 'deficit' : 'breakeven'),
            'previous_income' => $prevIncome,
            'previous_expense' => $prevExpense,
            'previous_net' => $prevNet,
            'income_change_pct' => $this->percentChange($incomeTotal, $prevIncome),
            'expense_change_pct' => $this->percentChange($expenseTotal, $prevExpense),
            'net_change' => round($netCashFlow - $prevNet, 2),
            'highest_inflow_bucket' => $highestInflowBucket,
            'highest_outflow_bucket' => $highestOutflowBucket,
        ];

        $expenseCategoryList = $this->finalizeCategories($expenseCategories, $expenseTotal);
        $incomeCategoryList = $this->finalizeCategories($incomeCategories, $incomeTotal);

        $wallets = $user->wallets()
            ->active()
            ->orderBy('name')
            ->get();

        $walletSnapshot = $wallets->map(fn (Wallet $wallet): array => [
            'id' => $wallet->id,
            'name' => $wallet->name,
            'type' => $wallet->type->label(),
            'balance' => (float) $wallet->balance,
            'formatted_balance' => $wallet->formattedBalance(),
        ])->all();

        $insights = $this->buildInsights(
            $period,
            $summary,
            $expenseCategoryList,
            $incomeCategoryList
        );

        return [
            'period' => $period,
            'summary' => $summary,
            'buckets' => $bucketList,
            'chart' => [
                'labels' => array_column($bucketList, 'label'),
                'full_labels' => array_column($bucketList, 'full_label'),
                'income' => array_column($bucketList, 'income'),
                'expense' => array_column($bucketList, 'expense'),
                'net' => array_column($bucketList, 'net'),
                'cumulative' => array_column($bucketList, 'cumulative_net'),
            ],
            'expense_categories' => $expenseCategoryList,
            'income_categories' => $incomeCategoryList,
            'wallets' => $walletSnapshot,
            'total_wallet_balance' => round((float) $wallets->sum('balance'), 2),
            'insights' => $insights,
            'transactions' => $transactions,
            'generated_at' => now(),
            'user_name' => $user->name,
            'user_email' => $user->email,
        ];
    }

    /**
     * Resolve period type, date bounds, comparison range, and navigation links.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolvePeriod(array $input): array
    {
        $now = now();
        $rawType = strtolower(trim((string) ($input['period'] ?? self::PERIOD_MONTHLY)));
        $type = array_key_exists($rawType, self::periodOptions()) ? $rawType : self::PERIOD_MONTHLY;

        $prevQuery = null;
        $nextQuery = null;

        switch ($type) {
            case self::PERIOD_DAILY:
                $day = $this->parseDate($input['date'] ?? null) ?? $now->copy();
                $start = $day->copy()->startOfDay();
                $end = $day->copy()->endOfDay();
                $comparisonStart = $day->copy()->subDay()->startOfDay();
                $comparisonEnd = $day->copy()->subDay()->endOfDay();
                $granularity = 'hour_block';
                $label = $day->format('l, d F Y');
                $shortLabel = $day->format('d M Y');
                $comparisonLabel = $comparisonStart->format('d M Y');
                $filenameSlug = 'daily-'.$day->format('Y-m-d');
                $queryParams = [
                    'period' => self::PERIOD_DAILY,
                    'date' => $day->format('Y-m-d'),
                ];
                $prevQuery = [
                    'period' => self::PERIOD_DAILY,
                    'date' => $day->copy()->subDay()->format('Y-m-d'),
                ];
                $nextQuery = [
                    'period' => self::PERIOD_DAILY,
                    'date' => $day->copy()->addDay()->format('Y-m-d'),
                ];
                $controlValue = $day->format('Y-m-d');
                break;

            case self::PERIOD_WEEKLY:
                $anchor = $this->parseDate($input['date'] ?? null) ?? $now->copy();
                $start = $anchor->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
                $end = $anchor->copy()->endOfWeek(CarbonInterface::SUNDAY)->endOfDay();
                $comparisonStart = $start->copy()->subWeek()->startOfDay();
                $comparisonEnd = $end->copy()->subWeek()->endOfDay();
                $granularity = 'day';
                $label = $start->format('d M').' - '.$end->format('d M Y');
                $shortLabel = $label;
                $comparisonLabel = $comparisonStart->format('d M').' - '.$comparisonEnd->format('d M Y');
                $filenameSlug = 'weekly-'.$start->format('Y-m-d').'-to-'.$end->format('Y-m-d');
                $queryParams = [
                    'period' => self::PERIOD_WEEKLY,
                    'date' => $start->format('Y-m-d'),
                ];
                $prevQuery = [
                    'period' => self::PERIOD_WEEKLY,
                    'date' => $start->copy()->subWeek()->format('Y-m-d'),
                ];
                $nextQuery = [
                    'period' => self::PERIOD_WEEKLY,
                    'date' => $start->copy()->addWeek()->format('Y-m-d'),
                ];
                $controlValue = $start->format('Y-m-d');
                break;

            case self::PERIOD_YEARLY:
                $year = $this->parseYear($input['year'] ?? null) ?? (int) $now->year;
                $start = Carbon::create($year, 1, 1, 0, 0, 0, $now->timezone)->startOfDay();
                $end = Carbon::create($year, 12, 31, 23, 59, 59, $now->timezone)->endOfDay();
                $comparisonStart = $start->copy()->subYear()->startOfDay();
                $comparisonEnd = $end->copy()->subYear()->endOfDay();
                $granularity = 'month';
                $label = 'Full Year '.$year;
                $shortLabel = (string) $year;
                $comparisonLabel = 'Year '.($year - 1);
                $filenameSlug = 'yearly-'.$year;
                $queryParams = [
                    'period' => self::PERIOD_YEARLY,
                    'year' => $year,
                ];
                $prevQuery = [
                    'period' => self::PERIOD_YEARLY,
                    'year' => $year - 1,
                ];
                $nextQuery = [
                    'period' => self::PERIOD_YEARLY,
                    'year' => $year + 1,
                ];
                $controlValue = (string) $year;
                break;

            case self::PERIOD_CUSTOM:
                $defaultStart = $now->copy()->startOfMonth();
                $defaultEnd = $now->copy();
                $parsedStart = $this->parseDate($input['start_date'] ?? null) ?? $defaultStart;
                $parsedEnd = $this->parseDate($input['end_date'] ?? null) ?? $defaultEnd;

                if ($parsedStart->gt($parsedEnd)) {
                    [$parsedStart, $parsedEnd] = [$parsedEnd, $parsedStart];
                }

                $start = $parsedStart->copy()->startOfDay();
                $end = $parsedEnd->copy()->endOfDay();
                $rangeDays = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

                $comparisonEnd = $start->copy()->subDay()->endOfDay();
                $comparisonStart = $comparisonEnd->copy()->subDays($rangeDays - 1)->startOfDay();

                $granularity = match (true) {
                    $rangeDays <= 1 => 'hour_block',
                    $rangeDays <= 14 => 'day',
                    $rangeDays <= 92 => 'week_span',
                    default => 'month',
                };

                $label = $start->isSameDay($end)
                    ? $start->format('d F Y')
                    : ($start->isSameYear($end)
                        ? $start->format('d M').' - '.$end->format('d M Y')
                        : $start->format('d M Y').' - '.$end->format('d M Y'));
                $shortLabel = $label;
                $comparisonLabel = $comparisonStart->isSameDay($comparisonEnd)
                    ? $comparisonStart->format('d M Y')
                    : $comparisonStart->format('d M').' - '.$comparisonEnd->format('d M Y');
                $filenameSlug = 'custom-'.$start->format('Y-m-d').'-to-'.$end->format('Y-m-d');
                $queryParams = [
                    'period' => self::PERIOD_CUSTOM,
                    'start_date' => $start->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                ];
                $controlValue = $start->format('Y-m-d');
                break;

            case self::PERIOD_MONTHLY:
            default:
                $month = $this->parseMonth($input['month'] ?? null) ?? $now->copy()->startOfMonth();
                $start = $month->copy()->startOfMonth()->startOfDay();
                $end = $month->copy()->endOfMonth()->endOfDay();
                $prevMonth = $start->copy()->subMonthNoOverflow();
                $nextMonth = $start->copy()->addMonthNoOverflow();
                $comparisonStart = $prevMonth->copy()->startOfMonth()->startOfDay();
                $comparisonEnd = $prevMonth->copy()->endOfMonth()->endOfDay();
                $granularity = 'month_week';
                $label = $start->format('F Y');
                $shortLabel = $start->format('M Y');
                $comparisonLabel = $prevMonth->format('F Y');
                $filenameSlug = 'monthly-'.$start->format('Y-m');
                $queryParams = [
                    'period' => self::PERIOD_MONTHLY,
                    'month' => $start->format('Y-m'),
                ];
                $prevQuery = [
                    'period' => self::PERIOD_MONTHLY,
                    'month' => $prevMonth->format('Y-m'),
                ];
                $nextQuery = [
                    'period' => self::PERIOD_MONTHLY,
                    'month' => $nextMonth->format('Y-m'),
                ];
                $controlValue = $start->format('Y-m');
                break;
        }

        return [
            'type' => $type,
            'type_label' => self::periodOptions()[$type],
            'start' => $start,
            'end' => $end,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'comparison_start' => $comparisonStart,
            'comparison_end' => $comparisonEnd,
            'comparison_label' => $comparisonLabel,
            'granularity' => $granularity,
            'label' => $label,
            'short_label' => $shortLabel,
            'filename_slug' => $filenameSlug,
            'query_params' => $queryParams,
            'prev_query' => $prevQuery,
            'next_query' => $nextQuery,
            'control_value' => $controlValue,
        ];
    }

    /**
     * Fetch aggregate income and expense totals for a date range in one query.
     *
     * @return array{income: float, expense: float}
     */
    private function fetchCashFlowTotals(User $user, CarbonInterface $start, CarbonInterface $end): array
    {
        $row = $user->transactions()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE 0 END), 0) as total_income, '.
                'COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE 0 END), 0) as total_expense',
                [TransactionType::Income->value, TransactionType::Expense->value]
            )
            ->toBase()
            ->first();

        return [
            'income' => round((float) ($row->total_income ?? 0), 2),
            'expense' => round((float) ($row->total_expense ?? 0), 2),
        ];
    }

    /**
     * Initialize ordered chart & table buckets for the resolved granularity.
     *
     * @return array<string, array<string, mixed>>
     */
    private function initializeBuckets(CarbonInterface $start, CarbonInterface $end, string $granularity): array
    {
        $buckets = [];

        if ($granularity === 'hour_block') {
            $blocks = [
                '00' => ['00-03', '00:00 - 03:59'],
                '04' => ['04-07', '04:00 - 07:59'],
                '08' => ['08-11', '08:00 - 11:59'],
                '12' => ['12-15', '12:00 - 15:59'],
                '16' => ['16-19', '16:00 - 19:59'],
                '20' => ['20-23', '20:00 - 23:59'],
            ];

            foreach ($blocks as $key => [$label, $fullLabel]) {
                $buckets[$key] = $this->emptyBucket($key, $label, $fullLabel);
            }

            return $buckets;
        }

        if ($granularity === 'day') {
            $cursor = $start->copy()->startOfDay();
            $endDay = $end->copy()->startOfDay();
            $spanDays = (int) $cursor->diffInDays($endDay) + 1;

            while ($cursor->lte($endDay)) {
                $key = $cursor->format('Y-m-d');
                $label = $spanDays <= 7 ? $cursor->format('D d') : $cursor->format('d M');
                $buckets[$key] = $this->emptyBucket($key, $label, $cursor->format('l, d M Y'));
                $cursor->addDay();
            }

            return $buckets;
        }

        if ($granularity === 'month_week') {
            $lastDay = (int) $end->day;
            $spans = [
                1 => [1, min(7, $lastDay)],
                2 => [8, min(14, $lastDay)],
                3 => [15, min(21, $lastDay)],
                4 => [22, min(28, $lastDay)],
            ];

            if ($lastDay >= 29) {
                $spans[5] = [29, $lastDay];
            }

            $monthShort = $start->format('M');
            foreach ($spans as $idx => [$fromDay, $toDay]) {
                $key = (string) $idx;
                $rangeText = $fromDay === $toDay
                    ? "{$fromDay} {$monthShort}"
                    : "{$fromDay}-{$toDay} {$monthShort}";
                $buckets[$key] = $this->emptyBucket($key, "Wk {$idx} ({$fromDay}-{$toDay})", "Week {$idx} ({$rangeText})");
            }

            return $buckets;
        }

        if ($granularity === 'week_span') {
            $cursor = $start->copy()->startOfDay();
            $endDay = $end->copy()->startOfDay();
            $idx = 0;

            while ($cursor->lte($endDay)) {
                $chunkEnd = $cursor->copy()->addDays(6);
                if ($chunkEnd->gt($endDay)) {
                    $chunkEnd = $endDay->copy();
                }

                $key = (string) $idx;
                $label = $cursor->isSameDay($chunkEnd)
                    ? $cursor->format('d M')
                    : $cursor->format('d').'-'.$chunkEnd->format('d M');
                $fullLabel = $cursor->isSameDay($chunkEnd)
                    ? $cursor->format('d M Y')
                    : $cursor->format('d M').' - '.$chunkEnd->format('d M Y');
                $buckets[$key] = $this->emptyBucket($key, $label, $fullLabel);

                $cursor->addDays(7);
                $idx++;
            }

            return $buckets;
        }

        // Default: monthly buckets.
        $cursor = $start->copy()->startOfMonth();
        $endMonth = $end->copy()->startOfMonth();
        $crossYear = ! $cursor->isSameYear($endMonth);

        while ($cursor->lte($endMonth)) {
            $key = $cursor->format('Y-m');
            $label = $crossYear ? $cursor->format('M y') : $cursor->format('M');
            $buckets[$key] = $this->emptyBucket($key, $label, $cursor->format('F Y'));
            $cursor->addMonthNoOverflow();
        }

        return $buckets;
    }

    /**
     * @return array{key: string, label: string, full_label: string, income: float, expense: float, net: float, cumulative_net: float}
     */
    private function emptyBucket(string $key, string $label, string $fullLabel): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'full_label' => $fullLabel,
            'income' => 0.0,
            'expense' => 0.0,
            'net' => 0.0,
            'cumulative_net' => 0.0,
        ];
    }

    private function resolveBucketKey(CarbonInterface $occurredAt, CarbonInterface $start, string $granularity): string
    {
        return match ($granularity) {
            'hour_block' => str_pad((string) (intdiv((int) $occurredAt->hour, 4) * 4), 2, '0', STR_PAD_LEFT),
            'day' => $occurredAt->format('Y-m-d'),
            'month_week' => (string) min(5, intdiv((int) $occurredAt->day - 1, 7) + 1),
            'week_span' => (string) intdiv(max(0, (int) $start->copy()->startOfDay()->diffInDays($occurredAt->copy()->startOfDay())), 7),
            default => $occurredAt->format('Y-m'),
        };
    }

    /**
     * @param  array<string, array{name: string, icon: string, amount: float, count: int}>  $bucket
     */
    private function accumulateCategory(array &$bucket, Transaction $tx, float $amount, string $fallbackName): void
    {
        $categoryId = $tx->category_transaction_id ? (string) $tx->category_transaction_id : 'none';
        if (! isset($bucket[$categoryId])) {
            $bucket[$categoryId] = [
                'name' => $tx->category?->name ?? $fallbackName,
                'icon' => $tx->category?->icon ?? ($tx->type === TransactionType::Income ? 'bi-arrow-down-left' : 'bi-tag'),
                'amount' => 0.0,
                'count' => 0,
            ];
        }

        $bucket[$categoryId]['amount'] += $amount;
        $bucket[$categoryId]['count']++;
    }

    /**
     * Sort category aggregates descending and calculate percentage shares.
     *
     * @param  array<string, array{name: string, icon: string, amount: float, count: int}>  $categories
     * @return list<array{name: string, icon: string, amount: float, count: int, percent: float, formatted_amount: string}>
     */
    private function finalizeCategories(array $categories, float $total): array
    {
        uasort($categories, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $result = [];
        foreach ($categories as $item) {
            $amount = round($item['amount'], 2);
            $result[] = [
                'name' => $item['name'],
                'icon' => $item['icon'],
                'amount' => $amount,
                'count' => $item['count'],
                'percent' => $total > 0 ? round(($amount / $total) * 100, 1) : 0.0,
                'formatted_amount' => Wallet::formatRupiah($amount),
            ];
        }

        return $result;
    }

    /**
     * Generate concise, human-readable cash flow analysis bullets.
     *
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $expenseCategories
     * @param  list<array<string, mixed>>  $incomeCategories
     * @return list<array{tone: string, title: string, detail: string}>
     */
    private function buildInsights(
        array $period,
        array $summary,
        array $expenseCategories,
        array $incomeCategories
    ): array {
        $insights = [];

        if ($summary['cashflow_count'] === 0) {
            $insights[] = [
                'tone' => 'neutral',
                'title' => 'No cash flow activity',
                'detail' => 'No income or expense transactions were recorded during '.$period['label'].'.',
            ];

            if ($summary['transfer_count'] > 0) {
                $insights[] = [
                    'tone' => 'info',
                    'title' => 'Internal transfers only',
                    'detail' => Wallet::formatRupiah($summary['transfer_total']).' moved across '.$summary['transfer_count'].' transfer(s). Transfers are excluded from cash flow totals.',
                ];
            }

            return $insights;
        }

        // 1. Net cash flow headline
        if ($summary['status'] === 'surplus') {
            $detail = 'You saved '.Wallet::formatRupiah($summary['net']).' more than you spent.';
            if ($summary['savings_rate'] !== null) {
                $detail .= ' Savings rate is '.number_format($summary['savings_rate'], 1).'%'
                    .($summary['savings_rate'] >= 20 ? ' (healthy margin above 20%).' : ' (target 20%+ for stronger buffer).');
            }
            $insights[] = [
                'tone' => 'positive',
                'title' => 'Positive Cash Flow (Surplus)',
                'detail' => $detail,
            ];
        } elseif ($summary['status'] === 'deficit') {
            $insights[] = [
                'tone' => 'warning',
                'title' => 'Negative Cash Flow (Deficit)',
                'detail' => 'Expenses exceeded income by '.Wallet::formatRupiah(abs($summary['net'])).'. Review top spending categories below to rebalance.',
            ];
        } else {
            $insights[] = [
                'tone' => 'neutral',
                'title' => 'Break-even Cash Flow',
                'detail' => 'Total income matched total expenses exactly in this period.',
            ];
        }

        // 2. Comparison vs previous equivalent period
        $prevLabel = $period['comparison_label'];
        if ($summary['previous_income'] > 0 || $summary['previous_expense'] > 0) {
            $parts = [];
            if ($summary['income_change_pct'] !== null) {
                $sign = $summary['income_change_pct'] >= 0 ? '+' : '';
                $parts[] = "income {$sign}".number_format($summary['income_change_pct'], 1).'%';
            }
            if ($summary['expense_change_pct'] !== null) {
                $sign = $summary['expense_change_pct'] >= 0 ? '+' : '';
                $parts[] = "expense {$sign}".number_format($summary['expense_change_pct'], 1).'%';
            }
            if ($parts !== []) {
                $netDiffPrefix = $summary['net_change'] >= 0 ? '+' : '';
                $insights[] = [
                    'tone' => $summary['net_change'] >= 0 ? 'positive' : 'warning',
                    'title' => 'vs '.$prevLabel,
                    'detail' => ucfirst(implode(' and ', $parts)).' (net cash flow '.$netDiffPrefix.Wallet::formatRupiah($summary['net_change']).').',
                ];
            }
        }

        // 3. Top spending driver
        if ($expenseCategories !== []) {
            $topExpense = $expenseCategories[0];
            $insights[] = [
                'tone' => $topExpense['percent'] >= 40 ? 'warning' : 'info',
                'title' => 'Top Spending: '.$topExpense['name'],
                'detail' => $topExpense['formatted_amount'].' ('.number_format($topExpense['percent'], 1).'% of expenses across '.$topExpense['count'].' transaction'.($topExpense['count'] === 1 ? '' : 's').').',
            ];
        }

        // 4. Top income source (when present) or daily burn pace
        if ($summary['days_count'] > 1 && $summary['expense'] > 0) {
            $insights[] = [
                'tone' => 'neutral',
                'title' => 'Average Daily Spending',
                'detail' => Wallet::formatRupiah(round($summary['avg_daily_expense'])).'/day across '.$summary['days_count'].' days'
                    .($summary['income'] > 0 ? ', vs '.Wallet::formatRupiah(round($summary['avg_daily_income'])).'/day average income.' : '.'),
            ];
        } elseif ($incomeCategories !== []) {
            $topIncome = $incomeCategories[0];
            $insights[] = [
                'tone' => 'positive',
                'title' => 'Main Income Source: '.$topIncome['name'],
                'detail' => $topIncome['formatted_amount'].' ('.number_format($topIncome['percent'], 1).'% of total income).',
            ];
        }

        // 5. Internal transfers excluded note
        if ($summary['transfer_count'] > 0) {
            $isSingular = $summary['transfer_count'] === 1;
            $insights[] = [
                'tone' => 'info',
                'title' => 'Transfers Excluded',
                'detail' => $summary['transfer_count'].' internal transfer'.($isSingular ? '' : 's').' totaling '.Wallet::formatRupiah($summary['transfer_total']).' '.($isSingular ? 'is' : 'are').' shown for reference and excluded from cash flow.',
            ];
        }

        return $insights;
    }

    private function percentChange(float $current, float $previous): ?float
    {
        if ($previous <= 0.004) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function parseDate(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', trim($value));

            return $parsed !== false ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseMonth(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m', trim($value));

            return $parsed !== false ? $parsed->startOfMonth() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseYear(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $year = (int) $value;

        return ($year >= 2000 && $year <= 2100) ? $year : null;
    }
}
