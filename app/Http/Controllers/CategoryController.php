<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        protected CategoryService $categoryService
    ) {}

    /**
     * Display system and family custom categories with filters and KPI summary.
     */
    public function index(Request $request): View
    {
        $filters = [
            'type' => in_array($request->query('type'), ['income', 'expense'], true) ? $request->query('type') : '',
            'status' => in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '',
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $user = $request->user()->load('family');
        $data = $this->categoryService->getFamilyCategoriesData($user, $filters);

        return view('categories.index', [
            'user' => $user,
            'categories' => $data['categories'],
            'summary' => $data['summary'],
            'filters' => $filters,
        ]);
    }

    /**
     * Store a newly created custom family category.
     */
    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->categoryService->createCategory($request->user(), $request->validated());

        return redirect()
            ->route('categories.index')
            ->with('success', 'Category created successfully.');
    }

    /**
     * Update an existing custom family category.
     */
    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $this->categoryService->updateCategory($request->user(), $category, $request->validated());

        return redirect()
            ->back()
            ->with('success', 'Category updated successfully.');
    }

    /**
     * Toggle active/inactive status of a custom family category.
     */
    public function toggle(Request $request, Category $category): RedirectResponse
    {
        $updated = $this->categoryService->toggleCategoryStatus($request->user(), $category);

        return redirect()
            ->back()
            ->with('success', $updated->is_active ? 'Category activated.' : 'Category deactivated.');
    }

    /**
     * Delete an unused custom family category.
     */
    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $deleted = $this->categoryService->deleteCategory($request->user(), $category);

        if (!$deleted) {
            return redirect()
                ->back()
                ->with('error', 'Category cannot be deleted because it has existing transactions. You can deactivate it instead.');
        }

        return redirect()
            ->back()
            ->with('success', 'Category deleted successfully.');
    }
}
