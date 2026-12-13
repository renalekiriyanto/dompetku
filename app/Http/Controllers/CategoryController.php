<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Http\Requests\Category\SaveCategoryRequest;
use App\Models\CategoryTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CategoryController extends Controller
{
    /**
     * Display the authenticated user's income and expense categories.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CategoryTransaction::class);

        $categories = $request->user()
            ->categories()
            ->orderBy('name')
            ->get();

        return view('pages.categories.index', [
            'incomeCategories' => $categories->where('type', CategoryType::Income)->values(),
            'expenseCategories' => $categories->where('type', CategoryType::Expense)->values(),
            'categoryTypes' => CategoryType::cases(),
            'availableIcons' => CategoryTransaction::AVAILABLE_ICONS,
        ]);
    }

    /**
     * Store a newly created category for the authenticated user.
     */
    public function store(SaveCategoryRequest $request): RedirectResponse
    {
        $category = $request->user()->categories()->create($request->validated());

        return redirect()
            ->route('categories.index')
            ->with('status', "Category \"{$category->name}\" has been added.");
    }

    /**
     * Update an existing category owned by the authenticated user.
     */
    public function update(SaveCategoryRequest $request, CategoryTransaction $category): RedirectResponse
    {
        Gate::authorize('update', $category);

        $category->update($request->validated());

        return redirect()
            ->route('categories.index')
            ->with('status', "Category \"{$category->name}\" has been updated.");
    }

    /**
     * Delete a category owned by the authenticated user.
     */
    public function destroy(CategoryTransaction $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        if ($category->transactions()->exists()) {
            return redirect()
                ->route('categories.index')
                ->withErrors([
                    'category' => "Category \"{$category->name}\" cannot be deleted because it has recorded transactions.",
                ]);
        }

        $categoryName = $category->name;
        $category->delete();

        return redirect()
            ->route('categories.index')
            ->with('status', "Category \"{$categoryName}\" has been deleted.");
    }
}
