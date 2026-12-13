<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransactionService
{
    /**
     * Create a transaction and atomically update the affected wallet balance(s).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $data): Transaction {
            $type = TransactionType::from((string) $data['type']);
            $walletId = (int) $data['wallet_id'];
            $targetWalletId = $type === TransactionType::Transfer ? (int) $data['target_wallet_id'] : null;

            $wallets = $this->lockWallets($user->id, [$walletId, $targetWalletId]);

            $transaction = $user->transactions()->create([
                'type' => $type,
                'wallet_id' => $walletId,
                'target_wallet_id' => $targetWalletId,
                'category_transaction_id' => $type === TransactionType::Transfer ? null : (int) $data['category_transaction_id'],
                'amount' => $data['amount'],
                'description' => $data['description'] ?? null,
                'occurred_at' => $data['occurred_at'],
            ]);

            $this->adjustBalances($wallets, $type, $walletId, $targetWalletId, (string) $data['amount'], direction: 1);
            $this->saveDirtyWallets($wallets);

            return $transaction;
        });
    }

    /**
     * Update a transaction by reversing its previous balance impact and applying the new one atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Transaction $transaction, array $data): Transaction
    {
        return DB::transaction(function () use ($transaction, $data): Transaction {
            $oldType = $transaction->type;
            $oldWalletId = (int) $transaction->wallet_id;
            $oldTargetWalletId = $transaction->target_wallet_id ? (int) $transaction->target_wallet_id : null;
            $oldAmount = (string) $transaction->amount;

            $newType = TransactionType::from((string) $data['type']);
            $newWalletId = (int) $data['wallet_id'];
            $newTargetWalletId = $newType === TransactionType::Transfer ? (int) $data['target_wallet_id'] : null;

            $wallets = $this->lockWallets($transaction->user_id, [
                $oldWalletId,
                $oldTargetWalletId,
                $newWalletId,
                $newTargetWalletId,
            ]);

            $this->adjustBalances($wallets, $oldType, $oldWalletId, $oldTargetWalletId, $oldAmount, direction: -1);

            $transaction->update([
                'type' => $newType,
                'wallet_id' => $newWalletId,
                'target_wallet_id' => $newTargetWalletId,
                'category_transaction_id' => $newType === TransactionType::Transfer ? null : (int) $data['category_transaction_id'],
                'amount' => $data['amount'],
                'description' => $data['description'] ?? null,
                'occurred_at' => $data['occurred_at'],
            ]);

            $this->adjustBalances($wallets, $newType, $newWalletId, $newTargetWalletId, (string) $data['amount'], direction: 1);
            $this->saveDirtyWallets($wallets);

            return $transaction;
        });
    }

    /**
     * Delete a transaction and atomically restore affected wallet balance(s).
     */
    public function delete(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            $walletId = (int) $transaction->wallet_id;
            $targetWalletId = $transaction->target_wallet_id ? (int) $transaction->target_wallet_id : null;

            $wallets = $this->lockWallets($transaction->user_id, [$walletId, $targetWalletId]);

            $this->adjustBalances(
                $wallets,
                $transaction->type,
                $walletId,
                $targetWalletId,
                (string) $transaction->amount,
                direction: -1
            );

            $this->saveDirtyWallets($wallets);
            $transaction->delete();
        });
    }

    /**
     * Lock involved user wallets in deterministic ID order to avoid deadlocks.
     *
     * @param  list<?int>  $ids
     * @return Collection<int, Wallet>
     */
    private function lockWallets(int $userId, array $ids): Collection
    {
        $uniqueIds = array_values(array_unique(array_filter($ids, fn (?int $id): bool => $id !== null)));
        sort($uniqueIds);

        if ($uniqueIds === []) {
            return collect();
        }

        return Wallet::query()
            ->where('user_id', $userId)
            ->whereIn('id', $uniqueIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Apply or reverse a transaction's balance effect across involved wallets.
     *
     * @param  Collection<int, Wallet>  $wallets
     */
    private function adjustBalances(
        Collection $wallets,
        TransactionType $type,
        int $walletId,
        ?int $targetWalletId,
        string $amount,
        int $direction
    ): void {
        $source = $wallets->get($walletId);
        if (! $source instanceof Wallet) {
            return;
        }

        if ($type === TransactionType::Income) {
            $this->applyDelta($source, $amount, $direction);

            return;
        }

        $this->applyDelta($source, $amount, -$direction);

        if ($type === TransactionType::Transfer && $targetWalletId !== null) {
            $target = $wallets->get($targetWalletId);
            if ($target instanceof Wallet) {
                $this->applyDelta($target, $amount, $direction);
            }
        }
    }

    /**
     * Adjust a single wallet's decimal balance using arbitrary-precision bcmath.
     */
    private function applyDelta(Wallet $wallet, string $amount, int $sign): void
    {
        $current = number_format((float) $wallet->balance, 2, '.', '');
        $delta = number_format((float) $amount, 2, '.', '');

        $wallet->balance = $sign >= 0
            ? bcadd($current, $delta, 2)
            : bcsub($current, $delta, 2);
    }

    /**
     * Persist only wallets whose balance actually changed.
     *
     * @param  Collection<int, Wallet>  $wallets
     */
    private function saveDirtyWallets(Collection $wallets): void
    {
        foreach ($wallets as $wallet) {
            if ($wallet->isDirty('balance')) {
                $wallet->save();
            }
        }
    }
}
