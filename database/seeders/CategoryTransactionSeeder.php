<?php

namespace Database\Seeders;

use App\Models\CategoryTransaction;
use App\Models\User;
use Illuminate\Database\Seeder;

class CategoryTransactionSeeder extends Seeder
{
    /**
     * Ensure every user has the default transaction categories.
     */
    public function run(): void
    {
        User::query()
            ->whereDoesntHave('categories')
            ->each(fn (User $user) => CategoryTransaction::seedDefaultsFor($user));
    }
}
