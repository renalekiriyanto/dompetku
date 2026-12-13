<?php

namespace App\Http\Requests\Category;

use App\Enums\CategoryType;
use App\Models\CategoryTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $category = $this->route('category');

        if ($category instanceof CategoryTransaction) {
            return $this->user()?->can('update', $category) ?? false;
        }

        return $this->user()?->can('create', CategoryTransaction::class) ?? false;
    }

    /**
     * Normalize category inputs prior to validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('name')) {
            $merged['name'] = trim((string) $this->input('name'));
        }

        if ($this->has('note')) {
            $note = trim((string) $this->input('note'));
            $merged['note'] = $note !== '' ? $note : null;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Validation rules for creating or updating a category.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $userId = $this->user()?->id;

        return [
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('category_transactions', 'name')
                    ->where(fn ($query) => $query
                        ->where('user_id', $userId)
                        ->where('type', $this->input('type')))
                    ->ignore($category instanceof CategoryTransaction ? $category->id : null),
            ],
            'type' => ['required', Rule::enum(CategoryType::class)],
            'icon' => ['required', 'string', Rule::in(array_keys(CategoryTransaction::AVAILABLE_ICONS))],
            'note' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * Human-readable attribute names for validation error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'category name',
            'type' => 'category type',
            'icon' => 'category logo',
            'note' => 'description',
        ];
    }
}
