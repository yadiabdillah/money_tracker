<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryApiController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    /**
     * Return monthly KPIs, category breakdown, and 6-month trend for the authenticated family.
     */
    public function monthly(Request $request): JsonResponse
    {
        $monthParam = $request->query('month');
        $month = is_string($monthParam) ? trim($monthParam) : null;

        if ($month !== null && $month !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'The given data was invalid.',
                    'details' => [
                        'month' => ['The month field must match the format Y-m.'],
                    ],
                ],
            ], 422);
        }

        $data = $this->dashboardService->getDashboardData($request->user(), $month !== '' ? $month : null);

        return response()->json([
            'success' => true,
            'data' => [
                'selected_month' => $data['selected_month'],
                'month_label' => $data['month_label'],
                'kpis' => $data['kpis'],
                'category_breakdown' => $data['category_breakdown'],
                'monthly_trend' => $data['monthly_trend'],
            ],
        ]);
    }
}
