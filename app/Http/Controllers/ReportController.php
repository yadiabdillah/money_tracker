<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
        protected TransactionService $transactionService
    ) {}

    /**
     * Display the family financial reports and analytics page.
     */
    public function index(Request $request): View
    {
        $filters = $this->reportService->normalizeFilters(
            $request->only(['start_date', 'end_date', 'account_id', 'type', 'category_id'])
        );

        $user = $request->user()->load('family');
        $reportData = $this->reportService->getReportData($user, $filters);
        $categories = $this->transactionService->getAccessibleCategories($user);
        $accounts = $this->transactionService->getAccessibleAccounts($user);

        return view('reports.index', array_merge([
            'user' => $user,
            'categories' => $categories,
            'accounts' => $accounts,
        ], $reportData));
    }

    /**
     * Stream filtered family transactions as a UTF-8 CSV download.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->reportService->normalizeFilters(
            $request->only(['start_date', 'end_date', 'account_id', 'type', 'category_id'])
        );

        $user = $request->user();
        $filename = 'money-tracker-report-' . Carbon::now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(
            function () use ($user, $filters): void {
                $handle = fopen('php://output', 'wb');
                if ($handle === false) {
                    return;
                }

                $this->reportService->writeCsvToStream($user, $filters, $handle);
                fclose($handle);
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }
}
