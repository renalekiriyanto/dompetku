<?php

namespace App\Enums;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';

    /**
     * Human-readable label for the transaction type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Expense => 'Expense',
            self::Transfer => 'Transfer',
        };
    }

    /**
     * Badge CSS class matching the transaction type.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Income => 'bg-emerald-soft text-emerald',
            self::Expense => 'bg-light text-muted border',
            self::Transfer => 'bg-info-soft text-info-emphasis',
        };
    }

    /**
     * Icon chip CSS class matching the transaction type.
     */
    public function chipClass(): string
    {
        return match ($this) {
            self::Income => 'icon-chip-emerald',
            self::Expense => 'icon-chip-danger',
            self::Transfer => 'icon-chip-info',
        };
    }

    /**
     * Amount text color CSS class.
     */
    public function amountClass(): string
    {
        return match ($this) {
            self::Income => 'text-emerald',
            self::Expense => 'text-dark',
            self::Transfer => 'text-secondary',
        };
    }

    /**
     * Sign prefix shown before formatted amounts.
     */
    public function amountPrefix(): string
    {
        return match ($this) {
            self::Income => '+ ',
            self::Expense => '- ',
            self::Transfer => '',
        };
    }
}
