<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryApiController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    /**
     * List active categories accessible to the authenticated user's family.
     */
    public function index(Request $request): JsonResponse
    {
        $categories = $this->transactionService->getAccessibleCategories($request->user());

        $type = $request->query('type');
        if (in_array($type, ['income', 'expense'], true)) {
            $categories = $categories->where('type', $type)->values();
        }

        $items = $categories->map(fn (Category $category): array => [
            'id' => $category->id,
            'family_id' => $category->family_id,
            'name' => $category->name,
            'type' => $category->type,
            'is_system' => $category->isSystem(),
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }
}
