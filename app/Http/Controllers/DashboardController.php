<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the authenticated user's financial overview dashboard.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $wallets = $user->wallets()
            ->active()
            ->orderBy('name')
            ->get();

        $recentTransactions = $user->transactions()
            ->with([
                'wallet:id,name',
                'targetWallet:id,name',
                'category:id,name,icon',
            ])
            ->latestOccurred()
            ->limit(5)
            ->get();

        $now = now();
        $currentMonthKey = $now->format('Y-m');
        $sixMonthsStart = $now->copy()->startOfMonth()->subMonths(5);
        $sixMonthsEnd = $now->copy()->endOfMonth();

        // Build ordered 6-month chart buckets in a single DB-agnostic range scan.
        $buckets = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $now->copy()->startOfMonth()->subMonths($i);
            $buckets[$month->format('Y-m')] = [
                'label' => $month->format('M'),
                'income' => 0.0,
                'expense' => 0.0,
            ];
        }

        $cashflowRows = $user->transactions()
            ->select(['type', 'amount', 'occurred_at'])
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->whereBetween('occurred_at', [$sixMonthsStart, $sixMonthsEnd])
            ->toBase()
            ->get();

        foreach ($cashflowRows as $row) {
            $monthKey = Carbon::parse($row->occurred_at)->format('Y-m');
            if (! isset($buckets[$monthKey])) {
                continue;
            }

            if ($row->type === TransactionType::Income->value) {
                $buckets[$monthKey]['income'] += (float) $row->amount;
            } elseif ($row->type === TransactionType::Expense->value) {
                $buckets[$monthKey]['expense'] += (float) $row->amount;
            }
        }

        $monthlyIncome = $buckets[$currentMonthKey]['income'] ?? 0.0;
        $monthlyExpense = $buckets[$currentMonthKey]['expense'] ?? 0.0;

        return view('pages.dashboard', [
            'wallets' => $wallets,
            'totalBalance' => $wallets->sum('balance'),
            'activeWalletsCount' => $wallets->count(),
            'isBalanceHidden' => (bool) $user->hide_wallet_balance,
            'recentTransactions' => $recentTransactions,
            'monthlyIncome' => $monthlyIncome,
            'monthlyExpense' => $monthlyExpense,
            'currentMonthLabel' => $now->format('F Y'),
            'chartLabels' => array_column($buckets, 'label'),
            'chartIncomeSeries' => array_column($buckets, 'income'),
            'chartExpenseSeries' => array_column($buckets, 'expense'),
        ]);
    }
}
