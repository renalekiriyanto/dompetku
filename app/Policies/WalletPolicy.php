<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wallet;

class WalletPolicy
{
    /**
     * Determine whether the user can view their wallets.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view a specific wallet.
     */
    public function view(User $user, Wallet $wallet): bool
    {
        return $wallet->user_id === $user->id;
    }

    /**
     * Determine whether the user can create wallets.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the wallet.
     */
    public function update(User $user, Wallet $wallet): bool
    {
        return $wallet->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the wallet.
     */
    public function delete(User $user, Wallet $wallet): bool
    {
        return $wallet->user_id === $user->id;
    }
}
