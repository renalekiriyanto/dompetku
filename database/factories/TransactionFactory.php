<?php

namespace Database\Factories;

use App\Enums\TransactionType;
use App\Models\CategoryTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'wallet_id' => Wallet::factory(),
            'target_wallet_id' => null,
            'category_transaction_id' => CategoryTransaction::factory(),
            'type' => TransactionType::Expense,
            'amount' => fake()->numberBetween(10000, 500000),
            'description' => fake()->sentence(3),
            'occurred_at' => now(),
        ];
    }

    /**
     * Configure the transaction as an income.
     */
    public function income(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => TransactionType::Income,
            'target_wallet_id' => null,
        ]);
    }

    /**
     * Configure the transaction as a wallet transfer.
     */
    public function transfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => TransactionType::Transfer,
            'target_wallet_id' => Wallet::factory(),
            'category_transaction_id' => null,
        ]);
    }
}
