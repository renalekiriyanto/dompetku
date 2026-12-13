<?php

namespace App\Enums;

enum WalletType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case EWallet = 'ewallet';

    /**
     * Human-readable label for the wallet type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Bank => 'Bank Account',
            self::EWallet => 'E-Wallet',
        };
    }

    /**
     * Bootstrap Icon class representing the wallet type.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Cash => 'bi-cash-coin',
            self::Bank => 'bi-bank',
            self::EWallet => 'bi-phone',
        };
    }

    /**
     * UI accent token used by wallet card icon chips.
     */
    public function accent(): string
    {
        return match ($this) {
            self::Cash => 'emerald',
            self::Bank => 'primary',
            self::EWallet => 'info',
        };
    }
}
