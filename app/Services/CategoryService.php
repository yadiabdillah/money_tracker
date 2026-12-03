<?php

namespace App\Services;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CategoryService
{
    /**
     * Retrieve accessible categories (system + family custom) with active transaction counts and summary KPIs.
     *
     * @param  array{type?: string, status?: string, search?: string}  $filters
     * @return array{categories: Collection, summary: array{total_count: int, system_count: int, custom_count: int, active_count: int}}
     */
    public function getFamilyCategoriesData(User $user, array $filters = []): array
    {
        $query = Category::forFamily($user->family_id)
            ->withCount([
                'transactions as transactions_count' => function (Builder $q) use ($user): void {
                    $q->notDeleted();
                    if ($user->family_id !== null) {
                        $q->forFamily((int) $user->family_id);
                    }
                },
            ]);

        $this->applyFilters($query, $filters);

        $categories = $query
            ->orderBy('type')
            ->orderByRaw('CASE WHEN family_id IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('name')
            ->get();

        $stats = Category::forFamily($user->family_id)
            ->selectRaw('
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN family_id IS NULL THEN 1 ELSE 0 END), 0) AS system_count,
                COALESCE(SUM(CASE WHEN family_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS custom_count,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_count
            ')
            ->first();

        return [
            'categories' => $categories,
            'summary' => [
                'total_count' => (int) ($stats->total_count ?? 0),
                'system_count' => (int) ($stats->system_count ?? 0),
                'custom_count' => (int) ($stats->custom_count ?? 0),
                'active_count' => (int) ($stats->active_count ?? 0),
            ],
        ];
    }

    /**
     * Create a new custom category scoped to the authenticated user's family.
     */
    public function createCategory(User $user, array $data): Category
    {
        abort_unless($user->family_id !== null, 403);

        return Category::create([
            'family_id' => (int) $user->family_id,
            'name' => trim((string) $data['name']),
            'type' => $data['type'],
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * Update an existing family custom category.
     */
    public function updateCategory(User $user, Category $category, array $data): Category
    {
        $this->ensureCategoryEditable($user, $category);

        $newType = $data['type'] ?? $category->type;
        if ($newType !== $category->type && $category->transactions()->notDeleted()->exists()) {
            abort(422, 'Category type cannot be changed because it has existing transactions.');
        }

        $category->fill([
            'name' => trim((string) $data['name']),
            'type' => $newType,
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) ($data['is_active'] ?? $category->is_active)
                : $category->is_active,
        ]);
        $category->save();

        return $category;
    }

    /**
     * Toggle the active status of a family custom category.
     */
    public function toggleCategoryStatus(User $user, Category $category): Category
    {
        $this->ensureCategoryEditable($user, $category);

        $category->is_active = !$category->is_active;
        $category->save();

        return $category;
    }

    /**
     * Delete a family custom category if it is not referenced by any transaction (including soft-deleted).
     */
    public function deleteCategory(User $user, Category $category): bool
    {
        $this->ensureCategoryEditable($user, $category);

        if ($category->transactions()->withTrashed()->exists()) {
            return false;
        }

        $category->delete();

        return true;
    }

    /**
     * Ensure the target category is a custom category belonging to the user's family.
     */
    private function ensureCategoryEditable(User $user, Category $category): void
    {
        if ($category->isSystem()) {
            abort(403, 'System categories cannot be modified.');
        }

        if ((int) $category->family_id !== (int) $user->family_id) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Apply optional type, status, and search filters onto the category query.
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $type = $filters['type'] ?? null;
        if (in_array($type, ['income', 'expense'], true)) {
            $query->where('type', $type);
        }

        $status = $filters['status'] ?? null;
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $search = isset($filters['search']) && is_string($filters['search'])
            ? trim($filters['search'])
            : '';

        if ($search !== '') {
            $term = '%' . addcslashes($search, '%_\\') . '%';
            $query->where('name', 'like', $term);
        }
    }
}
