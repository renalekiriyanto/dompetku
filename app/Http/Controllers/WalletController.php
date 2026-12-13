<?php

namespace App\Http\Controllers;

use App\Enums\WalletType;
use App\Http\Requests\Wallet\SaveWalletRequest;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WalletController extends Controller
{
    /**
     * Display the authenticated user's wallets and summary.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Wallet::class);

        $user = $request->user();
        $wallets = $user->wallets()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $activeWallets = $wallets->where('is_active', true);

        return view('pages.wallets.index', [
            'wallets' => $wallets,
            'activeWalletsCount' => $activeWallets->count(),
            'totalActiveBalance' => $activeWallets->sum('balance'),
            'isBalanceHidden' => (bool) $user->hide_wallet_balance,
            'walletTypes' => WalletType::cases(),
        ]);
    }

    /**
     * Store a newly created wallet for the authenticated user.
     */
    public function store(SaveWalletRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $validated['is_active'] ?? true;

        $wallet = $request->user()->wallets()->create($validated);

        return redirect()
            ->route('wallets.index')
            ->with('status', "Wallet \"{$wallet->name}\" has been added.");
    }

    /**
     * Update an existing wallet owned by the authenticated user.
     */
    public function update(SaveWalletRequest $request, Wallet $wallet): RedirectResponse
    {
        Gate::authorize('update', $wallet);

        $wallet->update($request->validated());

        return redirect()
            ->route('wallets.index')
            ->with('status', "Wallet \"{$wallet->name}\" has been updated.");
    }

    /**
     * Delete a wallet owned by the authenticated user.
     */
    public function destroy(Wallet $wallet): RedirectResponse
    {
        Gate::authorize('delete', $wallet);

        $hasTransactions = $wallet->transactions()->exists()
            || Transaction::where('target_wallet_id', $wallet->id)->exists();

        if ($hasTransactions) {
            return redirect()
                ->route('wallets.index')
                ->withErrors([
                    'wallet' => "Wallet \"{$wallet->name}\" cannot be deleted because it has recorded transactions. Deactivate it instead.",
                ]);
        }

        $walletName = $wallet->name;
        $wallet->delete();

        return redirect()
            ->route('wallets.index')
            ->with('status', "Wallet \"{$walletName}\" has been deleted.");
    }

    /**
     * Persist the user's dashboard/wallet balance visibility preference.
     */
    public function updateBalanceVisibility(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'hidden' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $hidden = array_key_exists('hidden', $validated) && $validated['hidden'] !== null
            ? (bool) $validated['hidden']
            : ! (bool) $user->hide_wallet_balance;

        $user->forceFill(['hide_wallet_balance' => $hidden])->save();

        if ($request->expectsJson()) {
            return response()->json(['hidden' => $hidden]);
        }

        return back();
    }
}
