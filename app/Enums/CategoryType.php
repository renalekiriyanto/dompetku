<?php

namespace App\Enums;

enum CategoryType: string
{
    case Income = 'income';
    case Expense = 'expense';

    /**
     * Human-readable label for the category type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Expense => 'Expense',
        };
    }

    /**
     * Icon chip CSS class matching the category type.
     */
    public function chipClass(): string
    {
        return match ($this) {
            self::Income => 'icon-chip-emerald',
            self::Expense => 'icon-chip-danger',
        };
    }
}
