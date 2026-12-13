<?php

namespace App\Policies;

use App\Models\CategoryTransaction;
use App\Models\User;

class CategoryTransactionPolicy
{
    /**
     * Determine whether the user can view their categories.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view a specific category.
     */
    public function view(User $user, CategoryTransaction $category): bool
    {
        return $category->user_id === $user->id;
    }

    /**
     * Determine whether the user can create categories.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the category.
     */
    public function update(User $user, CategoryTransaction $category): bool
    {
        return $category->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the category.
     */
    public function delete(User $user, CategoryTransaction $category): bool
    {
        return $category->user_id === $user->id;
    }
}
