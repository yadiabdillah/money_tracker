<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    /**
     * Display the family financial dashboard.
     */
    public function index(Request $request): View
    {
        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = null;
        }

        $user = $request->user()->load('family');
        $dashboardData = $this->dashboardService->getDashboardData($user, $month);

        return view('dashboard', array_merge(['user' => $user], $dashboardData));
    }
}
