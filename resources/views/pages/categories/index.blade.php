@extends('layouts.app')

@section('title', 'Categories')
@section('page-title', 'Categories')

@php
    $hasFormErrors = $errors->any() && ! $errors->has('category');

    $categorySections = [
        [
            'title' => 'Income Categories',
            'badge' => 'Income',
            'badgeClass' => 'bg-emerald-soft text-emerald',
            'addButtonClass' => 'btn-outline-emerald',
            'addModalTitle' => 'Add Income Category',
            'typeValue' => \App\Enums\CategoryType::Income->value,
            'items' => $incomeCategories,
            'emptyText' => 'No income categories yet.',
        ],
        [
            'title' => 'Expense Categories',
            'badge' => 'Expense',
            'badgeClass' => 'bg-light text-dark border',
            'addButtonClass' => 'btn-light border',
            'addModalTitle' => 'Add Expense Category',
            'typeValue' => \App\Enums\CategoryType::Expense->value,
            'items' => $expenseCategories,
            'emptyText' => 'No expense categories yet.',
        ],
    ];
@endphp

@section('content')
    <x-page-header
        title="Categories"
        subtitle="Organize how your income and expenses are grouped."
    >
        <button
            type="button"
            class="btn btn-emerald d-inline-flex align-items-center gap-2"
            data-bs-toggle="modal"
            data-bs-target="#categoryModal"
            data-category-mode="create"
            data-category-modal-title="Add Category"
            data-category-action="{{ route('categories.store') }}"
            data-category-type="expense"
            data-category-icon="bi-tag"
        >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Category</span>
        </button>
    </x-page-header>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="status">
            <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ session('status') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($errors->has('category'))
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0" aria-hidden="true"></i>
            <div>{{ $errors->first('category') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-4">
        @foreach ($categorySections as $section)
            <div class="col-12 col-lg-6">
                <div class="card app-card h-100">
                    <div class="card-header bg-white border-bottom py-3 px-3 px-sm-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                            <span class="badge {{ $section['badgeClass'] }} rounded-pill px-2 py-1">{{ $section['badge'] }}</span>
                            <h2 class="h6 fw-bold mb-0">{{ $section['title'] }}</h2>
                        </div>
                        <button
                            type="button"
                            class="btn btn-sm {{ $section['addButtonClass'] }} flex-shrink-0"
                            data-bs-toggle="modal"
                            data-bs-target="#categoryModal"
                            data-category-mode="create"
                            data-category-modal-title="{{ $section['addModalTitle'] }}"
                            data-category-action="{{ route('categories.store') }}"
                            data-category-type="{{ $section['typeValue'] }}"
                            data-category-icon="{{ $section['typeValue'] === 'income' ? 'bi-briefcase' : 'bi-tag' }}"
                        >
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add
                        </button>
                    </div>

                    @if ($section['items']->isEmpty())
                        <div class="card-body py-5 text-center text-muted small">
                            {{ $section['emptyText'] }}
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach ($section['items'] as $category)
                                <div class="list-group-item px-3 px-sm-4 py-3 d-flex align-items-center justify-content-between gap-2 gap-sm-3">
                                    <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
                                        <span class="icon-chip {{ $category->type->chipClass() }} flex-shrink-0">
                                            <i class="bi {{ $category->icon }}" aria-hidden="true"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="fw-medium text-dark text-break">{{ $category->name }}</div>
                                            @if ($category->note)
                                                <div class="text-muted small text-break">{{ $category->note }}</div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-light border d-inline-flex align-items-center justify-content-center"
                                            aria-label="Edit {{ $category->name }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#categoryModal"
                                            data-category-mode="edit"
                                            data-category-modal-title="Edit Category — {{ $category->name }}"
                                            data-category-action="{{ route('categories.update', $category) }}"
                                            data-category-type="{{ $category->type->value }}"
                                            data-category-name="{{ $category->name }}"
                                            data-category-icon="{{ $category->icon }}"
                                            data-category-note="{{ $category->note }}"
                                        >
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                            <span class="d-none d-sm-inline ms-1">Edit</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-icon-subtle text-danger"
                                            aria-label="Delete {{ $category->name }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteCategoryModal"
                                            data-category-name="{{ $category->name }}"
                                            data-category-delete-action="{{ route('categories.destroy', $category) }}"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endsection

@push('modals')
    {{-- Add / Edit Category Modal --}}
    <div
        class="modal fade"
        id="categoryModal"
        tabindex="-1"
        aria-labelledby="categoryModalLabel"
        aria-hidden="true"
        @if ($hasFormErrors) data-open-on-load="true" @endif
    >
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h6 fw-bold" id="categoryModalLabel">
                        {{ old('_category_mode') === 'edit' ? 'Edit Category' : 'Add Category' }}
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form
                    id="categoryForm"
                    method="POST"
                    action="{{ old('_category_action', route('categories.store')) }}"
                    data-category-store-action="{{ route('categories.store') }}"
                    aria-labelledby="categoryModalLabel"
                >
                    @csrf
                    <input type="hidden" name="_method" id="categoryFormMethod" value="{{ old('_method', 'POST') }}">
                    <input type="hidden" name="_category_action" id="categoryFormActionState" value="{{ old('_category_action', route('categories.store')) }}">
                    <input type="hidden" name="_category_mode" id="categoryFormMode" value="{{ old('_category_mode', 'create') }}">

                    <div class="modal-body p-3 p-sm-4">
                        <div class="mb-3">
                            <label for="catType" class="form-label small fw-medium">
                                Category Type <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                id="catType"
                                name="type"
                                class="form-select @error('type') is-invalid @enderror"
                                data-category-type-select
                                required
                                @error('type') aria-invalid="true" aria-describedby="catTypeError" @enderror
                            >
                                @foreach ($categoryTypes as $categoryType)
                                    <option value="{{ $categoryType->value }}" @selected(old('type', 'expense') === $categoryType->value)>
                                        {{ $categoryType->label() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('type')
                                <div id="catTypeError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="catName" class="form-label small fw-medium">
                                Category Name <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="catName"
                                name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name') }}"
                                placeholder="e.g. Makanan, Transportasi"
                                maxlength="80"
                                autocomplete="off"
                                required
                                @error('name') aria-invalid="true" aria-describedby="catNameError" @enderror
                            >
                            @error('name')
                                <div id="catNameError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <fieldset class="mb-3">
                            <legend class="form-label small fw-medium mb-2">
                                Choose Logo <span class="text-danger" aria-hidden="true">*</span>
                            </legend>
                            <div class="category-icon-grid" role="radiogroup" aria-label="Category Logo">
                                @foreach ($availableIcons as $iconClass => $iconLabel)
                                    @php
                                        $iconId = 'catIcon_'.str_replace('-', '_', $iconClass);
                                    @endphp
                                    <div>
                                        <input
                                            type="radio"
                                            class="btn-check"
                                            name="icon"
                                            id="{{ $iconId }}"
                                            value="{{ $iconClass }}"
                                            autocomplete="off"
                                            @checked(old('icon', 'bi-tag') === $iconClass)
                                            required
                                        >
                                        <label
                                            class="category-icon-option w-100"
                                            for="{{ $iconId }}"
                                            title="{{ $iconLabel }}"
                                            aria-label="{{ $iconLabel }}"
                                        >
                                            <i class="bi {{ $iconClass }}" aria-hidden="true"></i>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            @error('icon')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </fieldset>

                        <div class="mb-0">
                            <label for="catNote" class="form-label small fw-medium">Short Description</label>
                            <input
                                type="text"
                                id="catNote"
                                name="note"
                                class="form-control @error('note') is-invalid @enderror"
                                value="{{ old('note') }}"
                                placeholder="Optional note"
                                maxlength="160"
                                @error('note') aria-invalid="true" aria-describedby="catNoteError" @enderror
                            >
                            @error('note')
                                <div id="catNoteError" class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-emerald" data-category-submit-btn>
                            {{ old('_category_mode') === 'edit' ? 'Save Changes' : 'Save Category' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Delete Category Confirmation Modal --}}
    <div class="modal fade" id="deleteCategoryModal" tabindex="-1" aria-labelledby="deleteCategoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <form id="deleteCategoryForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body p-4 text-center">
                        <span class="icon-chip icon-chip-danger icon-chip-lg mx-auto mb-3">
                            <i class="bi bi-trash fs-4" aria-hidden="true"></i>
                        </span>
                        <h2 class="h6 fw-bold mb-1" id="deleteCategoryModalLabel">Delete Category?</h2>
                        <p class="text-muted small mb-4">
                            Are you sure you want to delete <strong data-delete-category-name>this category</strong>? This action cannot be undone.
                        </p>
                        <div class="d-flex gap-2 justify-content-center">
                            <button type="button" class="btn btn-light border flex-fill" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger flex-fill">Delete</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush
