<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use DatabaseTransactions;

    private function createFamilySetup(string $familyName = 'Report Family', string $inviteCode = 'RPT00001', string $emailPrefix = 'report'): array
    {
        $family = Family::create([
            'name' => $familyName,
            'invite_code' => $inviteCode,
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => $familyName . ' Admin',
            'email' => $emailPrefix . '_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $bankAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [$family, $user, $bankAccount];
    }

    public function test_guest_is_redirected_to_login_from_reports_and_export(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/reports/export')->assertRedirect('/login');
    }

    public function test_reports_index_defaults_to_current_month_and_renders_empty_state(): void
    {
        [$family, $user] = $this->createFamilySetup('Empty Report Family', 'RPTEMPTY1', 'empty_rpt');

        $expectedStart = Carbon::now()->startOfMonth()->toDateString();
        $expectedEnd = Carbon::now()->endOfMonth()->toDateString();

        $response = $this->actingAs($user)->get('/reports');

        $response->assertStatus(200);
        $response->assertViewIs('reports.index');
        $response->assertViewHas('filters', [
            'start_date' => $expectedStart,
            'end_date' => $expectedEnd,
            'account_id' => null,
            'type' => 'all',
            'category_id' => null,
        ]);
        $response->assertViewHas('kpis', [
            'total_income' => 0.0,
            'total_expense' => 0.0,
            'net_savings' => 0.0,
            'savings_rate' => 0.0,
            'transaction_count' => 0,
            'transfer_volume' => 0.0,
        ]);
        $response->assertViewHas('trend', function (array $trend) {
            return $trend['granularity'] === 'daily'
                && $trend['has_data'] === false;
        });
        $response->assertViewHas('category_breakdown', [
            'expense_items' => [],
            'income_items' => [],
            'all_items' => [],
            'has_expense_data' => false,
            'has_income_data' => false,
        ]);
        $response->assertViewHas('account_flows', function (array $flows) {
            return count($flows) === 1
                && (float) $flows[0]['inflow'] === 0.0
                && (float) $flows[0]['outflow'] === 0.0
                && (float) $flows[0]['net_flow'] === 0.0
                && (int) $flows[0]['transaction_count'] === 0;
        });
        $response->assertViewHas('transactions', function ($transactions) {
            return $transactions instanceof LengthAwarePaginator
                && $transactions->isEmpty();
        });
    }

    public function test_reports_index_computes_kpis_excluding_transfers_and_deleted_records(): void
    {
        [$family, $user, $bankAccount] = $this->createFamilySetup('KPI Report Family', 'RPTKPI01', 'kpi_rpt');

        $walletAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Cash Wallet',
            'account_type' => 'cash',
            'initial_balance' => 0.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Salary Report',
            'type' => 'income',
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Food Report',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $transportCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Transport Report',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $currentMonthDate = Carbon::now()->startOfMonth()->addDay()->toDateString();
        $prevMonthDate = Carbon::now()->subMonth()->startOfMonth()->addDay()->toDateString();

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 5000000,
            'description' => 'Monthly Salary',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 1500000,
            'description' => 'Groceries',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $transportCat->id,
            'type' => 'expense',
            'amount' => 500000,
            'description' => 'Fuel',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        // Transfer: excluded from total_income, total_expense, net_savings, savings_rate, trend, and category_breakdown
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'transfer_account_id' => $walletAccount->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 750000,
            'description' => 'Wallet Topup',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        // Previous month income: excluded by default current-month filter
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 1000000,
            'description' => 'Previous Month Bonus',
            'transaction_date' => $prevMonthDate,
            'is_deleted' => false,
        ]);

        // Flagged deleted: must be excluded
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 999999,
            'description' => 'Flagged Deleted Expense',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => true,
        ]);

        // Soft-deleted via deleted_at: must be excluded
        $softDeleted = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 888888,
            'description' => 'Soft Deleted Expense',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);
        $softDeleted->delete();

        $response = $this->actingAs($user)->get('/reports');

        $response->assertStatus(200);
        $response->assertViewHas('kpis', [
            'total_income' => 5000000.0,
            'total_expense' => 2000000.0,
            'net_savings' => 3000000.0,
            'savings_rate' => 60.0,
            'transaction_count' => 4,
            'transfer_volume' => 750000.0,
        ]);

        $response->assertViewHas('trend', function (array $trend) {
            return $trend['granularity'] === 'daily'
                && $trend['has_data'] === true
                && array_sum($trend['incomes']) === 5000000.0
                && array_sum($trend['expenses']) === 2000000.0;
        });

        $response->assertViewHas('category_breakdown', function (array $breakdown) {
            $expenseItems = $breakdown['expense_items'];
            $incomeItems = $breakdown['income_items'];

            return $breakdown['has_expense_data'] === true
                && $breakdown['has_income_data'] === true
                && count($expenseItems) === 2
                && $expenseItems[0]['name'] === 'Food Report'
                && (float) $expenseItems[0]['total'] === 1500000.0
                && (float) $expenseItems[0]['percentage'] === 75.0
                && $expenseItems[1]['name'] === 'Transport Report'
                && (float) $expenseItems[1]['total'] === 500000.0
                && (float) $expenseItems[1]['percentage'] === 25.0
                && count($incomeItems) === 1
                && $incomeItems[0]['name'] === 'Salary Report'
                && (float) $incomeItems[0]['total'] === 5000000.0
                && (float) $incomeItems[0]['percentage'] === 100.0;
        });

        $response->assertViewHas('account_flows', function (array $flows) use ($bankAccount, $walletAccount) {
            $byId = collect($flows)->keyBy('id');
            $bank = $byId->get($bankAccount->id);
            $wallet = $byId->get($walletAccount->id);

            return $bank !== null
                && $wallet !== null
                && (float) $bank['inflow'] === 5000000.0
                && (float) $bank['outflow'] === 2750000.0
                && (float) $bank['net_flow'] === 2250000.0
                && (int) $bank['transaction_count'] === 4
                && (float) $wallet['inflow'] === 750000.0
                && (float) $wallet['outflow'] === 0.0
                && (float) $wallet['net_flow'] === 750000.0
                && (int) $wallet['transaction_count'] === 1;
        });

        $response->assertViewHas('transactions', function ($transactions) {
            $descriptions = $transactions->pluck('description');

            return $transactions instanceof LengthAwarePaginator
                && $transactions->total() === 4
                && !$descriptions->contains('Previous Month Bonus')
                && !$descriptions->contains('Flagged Deleted Expense')
                && !$descriptions->contains('Soft Deleted Expense')
                && $transactions->first()->relationLoaded('category')
                && $transactions->first()->relationLoaded('user')
                && $transactions->first()->relationLoaded('account')
                && $transactions->first()->relationLoaded('transferAccount');
        });
    }

    public function test_reports_index_filters_by_date_range_account_type_and_category(): void
    {
        [$family, $user, $bankAccount] = $this->createFamilySetup('Filter Report Family', 'RPTFLT01', 'filter_rpt');

        $walletAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Travel Wallet',
            'account_type' => 'cash',
            'initial_balance' => 0.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Dining',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $utilCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Utilities',
            'type' => 'expense',
            'is_active' => true,
        ]);

        // Jan - Mar transactions (> 45 day span triggers monthly trend granularity)
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 4000000,
            'description' => 'Jan Salary',
            'transaction_date' => '2026-01-15',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 300000,
            'description' => 'Feb Bank Dining',
            'transaction_date' => '2026-02-10',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $walletAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 150000,
            'description' => 'Mar Wallet Dining',
            'transaction_date' => '2026-03-05',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $walletAccount->id,
            'category_id' => $utilCat->id,
            'type' => 'expense',
            'amount' => 200000,
            'description' => 'Mar Wallet Utilities',
            'transaction_date' => '2026-03-10',
            'is_deleted' => false,
        ]);

        // Transfer from bank -> wallet
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bankAccount->id,
            'transfer_account_id' => $walletAccount->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 500000,
            'description' => 'Fund Travel Wallet',
            'transaction_date' => '2026-02-20',
            'is_deleted' => false,
        ]);

        // Outside range (April)
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $walletAccount->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 99000,
            'description' => 'Apr Out Of Range',
            'transaction_date' => '2026-04-02',
            'is_deleted' => false,
        ]);

        // 1. Wide date range (reversed start/end should normalize & swap, > 45 days uses monthly granularity)
        $rangeResponse = $this->actingAs($user)->get('/reports?start_date=2026-03-31&end_date=2026-01-01');
        $rangeResponse->assertStatus(200);
        $rangeResponse->assertViewHas('filters', [
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'account_id' => null,
            'type' => 'all',
            'category_id' => null,
        ]);
        $rangeResponse->assertViewHas('trend', function (array $trend) {
            return $trend['granularity'] === 'monthly'
                && $trend['has_data'] === true;
        });
        $rangeResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_income'] === 4000000.0
                && $kpis['total_expense'] === 650000.0
                && $kpis['transaction_count'] === 5
                && $kpis['transfer_volume'] === 500000.0;
        });

        // 2. Account filter on destination wallet includes both wallet expenses and incoming transfer
        $accountResponse = $this->actingAs($user)->get('/reports?' . http_build_query([
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'account_id' => $walletAccount->id,
        ]));
        $accountResponse->assertStatus(200);
        $accountResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_income'] === 0.0
                && $kpis['total_expense'] === 350000.0
                && $kpis['transaction_count'] === 3
                && $kpis['transfer_volume'] === 500000.0;
        });

        // 3. Combined account + type + category filter
        $combinedResponse = $this->actingAs($user)->get('/reports?' . http_build_query([
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'account_id' => $walletAccount->id,
            'type' => 'expense',
            'category_id' => $foodCat->id,
        ]));
        $combinedResponse->assertStatus(200);
        $combinedResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_income'] === 0.0
                && $kpis['total_expense'] === 150000.0
                && $kpis['transaction_count'] === 1
                && $kpis['transfer_volume'] === 0.0;
        });
        $combinedResponse->assertViewHas('transactions', function ($transactions) {
            return $transactions->total() === 1
                && $transactions->first()->description === 'Mar Wallet Dining';
        });

        // 4. Type = transfer filter
        $transferResponse = $this->actingAs($user)->get('/reports?' . http_build_query([
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'type' => 'transfer',
        ]));
        $transferResponse->assertStatus(200);
        $transferResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_income'] === 0.0
                && $kpis['total_expense'] === 0.0
                && $kpis['transaction_count'] === 1
                && $kpis['transfer_volume'] === 500000.0;
        });
    }

    public function test_reports_index_enforces_family_isolation(): void
    {
        [$familyA, $userA, $accountA] = $this->createFamilySetup('Family Alpha', 'RPTALP01', 'alpha_rpt');
        [$familyB, $userB, $accountB] = $this->createFamilySetup('Family Beta', 'RPTBET02', 'beta_rpt');

        $catA = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Groceries',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Luxury',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $today = Carbon::now()->toDateString();

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $accountA->id,
            'category_id' => $catA->id,
            'type' => 'expense',
            'amount' => 120000,
            'description' => 'Alpha Expense Only',
            'transaction_date' => $today,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 9500000,
            'description' => 'Beta Secret Expense',
            'transaction_date' => $today,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->get('/reports');

        $response->assertStatus(200);
        $response->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_expense'] === 120000.0
                && $kpis['transaction_count'] === 1;
        });
        $response->assertViewHas('account_flows', function (array $flows) use ($accountA, $accountB) {
            $ids = collect($flows)->pluck('id');

            return $ids->contains($accountA->id) && !$ids->contains($accountB->id);
        });
        $response->assertViewHas('transactions', function ($transactions) {
            $descriptions = $transactions->pluck('description');

            return $transactions->total() === 1
                && $descriptions->contains('Alpha Expense Only')
                && !$descriptions->contains('Beta Secret Expense');
        });
        $response->assertDontSee('Beta Secret Expense');
        $response->assertDontSee('Beta Luxury');

        // Attempting to filter by Family B's account_id must not expose Family B records
        $crossAccountResponse = $this->actingAs($userA)->get('/reports?account_id=' . $accountB->id);
        $crossAccountResponse->assertStatus(200);
        $crossAccountResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['transaction_count'] === 0 && $kpis['total_expense'] === 0.0;
        });
    }

    public function test_reports_export_streams_utf8_csv_with_bom_filters_and_formula_sanitization(): void
    {
        [$familyA, $userA, $bankAccount] = $this->createFamilySetup('Export Family', 'RPTEXP01', 'export_rpt');
        [$familyB, $userB, $accountB] = $this->createFamilySetup('Other Export Family', 'RPTEXP02', 'other_exp');

        $walletAccount = Account::create([
            'family_id' => $familyA->id,
            'name' => 'Petty Cash',
            'account_type' => 'cash',
            'initial_balance' => 0.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $expenseCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Office Supplies',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $otherCatB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Private B',
            'type' => 'expense',
            'is_active' => true,
        ]);

        // Matching rows in February 2026
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $bankAccount->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 125000.50,
            'description' => '=SUM(A1:A2)',
            'transaction_date' => '2026-02-15',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $bankAccount->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 45000,
            'description' => '+cmd|calc',
            'transaction_date' => '2026-02-14',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $bankAccount->id,
            'transfer_account_id' => $walletAccount->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 300000,
            'description' => '@HYPERLINK("http://evil")',
            'transaction_date' => '2026-02-13',
            'is_deleted' => false,
        ]);

        // Excluded: deleted
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $bankAccount->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 77777,
            'description' => 'Deleted Row Should Not Export',
            'transaction_date' => '2026-02-12',
            'is_deleted' => true,
        ]);

        // Excluded: outside date filter
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $bankAccount->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 88888,
            'description' => 'January Row Filtered Out',
            'transaction_date' => '2026-01-20',
            'is_deleted' => false,
        ]);

        // Excluded: other family
        Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $otherCatB->id,
            'type' => 'expense',
            'amount' => 99999,
            'description' => 'Family B Secret Row',
            'transaction_date' => '2026-02-15',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->get('/reports/export?' . http_build_query([
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
        ]));

        $response->assertStatus(200);

        $contentType = strtolower((string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('text/csv', $contentType);
        $this->assertStringContainsString('utf-8', $contentType);

        $disposition = (string) $response->headers->get('Content-Disposition');
        $expectedFilename = 'money-tracker-report-' . Carbon::now()->format('Y-m-d') . '.csv';
        $this->assertStringContainsString($expectedFilename, $disposition);

        $rawCsv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $rawCsv);

        $csvBody = substr($rawCsv, 3);
        $lines = preg_split("/\r\n|\n|\r/", trim($csvBody));
        $rows = array_map('str_getcsv', $lines);

        $this->assertCount(4, $rows); // 1 header + 3 matching rows
        $this->assertSame(
            ['Date', 'Type', 'Category', 'Account', 'Transfer To', 'Description', 'Amount', 'Recorded By'],
            $rows[0]
        );

        // Row 1: 2026-02-15 expense with '=' prefix sanitized
        $this->assertSame('2026-02-15', $rows[1][0]);
        $this->assertSame('Office Supplies', $rows[1][2]);
        $this->assertSame('Main Bank', $rows[1][3]);
        $this->assertSame("'=SUM(A1:A2)", $rows[1][5]);
        $this->assertSame('125000.50', $rows[1][6]);

        // Row 2: 2026-02-14 expense with '+' prefix sanitized
        $this->assertSame("'+cmd|calc", $rows[2][5]);
        $this->assertSame('45000.00', $rows[2][6]);

        // Row 3: 2026-02-13 transfer with '@' prefix sanitized and Transfer To populated
        $this->assertSame('Main Bank', $rows[3][3]);
        $this->assertSame('Petty Cash', $rows[3][4]);
        $this->assertSame("'@HYPERLINK(\"http://evil\")", $rows[3][5]);
        $this->assertSame('300000.00', $rows[3][6]);

        // Ensure excluded records do not appear
        $this->assertStringNotContainsString('Deleted Row Should Not Export', $csvBody);
        $this->assertStringNotContainsString('January Row Filtered Out', $csvBody);
        $this->assertStringNotContainsString('Family B Secret Row', $csvBody);
    }
}
