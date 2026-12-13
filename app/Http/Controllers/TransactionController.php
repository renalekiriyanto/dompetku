<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Http\Requests\Transaction\SaveTransactionRequest;
use App\Models\Transaction;
use App\Services\TransactionService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(
        private readonly TransactionService $transactionService
    ) {}

    /**
     * Display paginated, filtered transactions for the authenticated user.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Transaction::class);

        $user = $request->user();
        $filters = $this->resolveFilters($request);

        $baseQuery = $user->transactions()->filter($filters);

        $summary = (clone $baseQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as total_expense
            ")
            ->toBase()
            ->first();

        $transactions = $baseQuery
            ->with([
                'wallet:id,name,type',
                'targetWallet:id,name,type',
                'category:id,name,icon,type',
            ])
            ->latestOccurred()
            ->paginate(15)
            ->withQueryString();

        $wallets = $user->wallets()
            ->select(['id', 'name', 'type', 'is_active'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $categories = $user->categories()
            ->select(['id', 'name', 'type', 'icon'])
            ->orderBy('name')
            ->get();

        return view('pages.transactions.index', [
            'transactions' => $transactions,
            'wallets' => $wallets,
            'categories' => $categories,
            'incomeCategories' => $categories->where('type', CategoryType::Income)->values(),
            'expenseCategories' => $categories->where('type', CategoryType::Expense)->values(),
            'filters' => [
                'type' => $filters['type'] ?? 'all',
                'category_id' => $filters['category_id'],
                'date_from' => $filters['date_from']?->format('Y-m-d') ?? '',
                'date_to' => $filters['date_to']?->format('Y-m-d') ?? '',
                'search' => $filters['search'] ?? '',
            ],
            'filteredIncome' => (float) ($summary->total_income ?? 0),
            'filteredExpense' => (float) ($summary->total_expense ?? 0),
            'transactionTypes' => TransactionType::cases(),
        ]);
    }

    /**
     * Store a newly created transaction and update wallet balances atomically.
     */
    public function store(SaveTransactionRequest $request): RedirectResponse
    {
        $this->transactionService->create($request->user(), $request->validated());

        return redirect()
            ->route('transactions.index')
            ->with('status', 'Transaction has been recorded.');
    }

    /**
     * Update an existing transaction and reconcile wallet balances atomically.
     */
    public function update(SaveTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('update', $transaction);

        $this->transactionService->update($transaction, $request->validated());

        return redirect()
            ->route('transactions.index')
            ->with('status', 'Transaction has been updated.');
    }

    /**
     * Delete a transaction and restore affected wallet balances atomically.
     */
    public function destroy(Transaction $transaction): RedirectResponse
    {
        Gate::authorize('delete', $transaction);

        $this->transactionService->delete($transaction);

        return redirect()
            ->route('transactions.index')
            ->with('status', 'Transaction has been deleted.');
    }

    /**
     * Sanitize query filter parameters without failing on malformed inputs.
     *
     * @return array{type: ?string, category_id: ?int, date_from: ?CarbonInterface, date_to: ?CarbonInterface, search: ?string}
     */
    private function resolveFilters(Request $request): array
    {
        $rawType = (string) $request->query('type', '');
        $type = TransactionType::tryFrom($rawType)?->value;

        $rawCategory = $request->query('category_id');
        $categoryId = is_numeric($rawCategory) && (int) $rawCategory > 0 ? (int) $rawCategory : null;

        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        if ($dateFrom && $dateTo && $dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $search = trim((string) $request->query('q', ''));

        return [
            'type' => $type,
            'category_id' => $categoryId,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'search' => $search !== '' ? $search : null,
        ];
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
}
