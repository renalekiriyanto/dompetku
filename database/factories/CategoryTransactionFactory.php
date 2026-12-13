<?php

namespace Database\Factories;

use App\Enums\CategoryType;
use App\Models\CategoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategoryTransaction>
 */
class CategoryTransactionFactory extends Factory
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
            'name' => fake()->unique()->word(),
            'type' => fake()->randomElement(CategoryType::cases()),
            'icon' => fake()->randomElement(array_keys(CategoryTransaction::AVAILABLE_ICONS)),
            'note' => fake()->sentence(4),
        ];
    }
}
