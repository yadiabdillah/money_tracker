<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
    }

    public function test_empty_state_dashboard_renders_zeroed_metrics_for_new_family(): void
    {
        $family = Family::create([
            'name' => 'Empty Test Family',
            'invite_code' => 'EMPTY999',
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => 'Empty User',
            'email' => 'empty_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200);
        $response->assertViewIs('dashboard');
        $response->assertViewHas('selected_month', Carbon::now()->format('Y-m'));
        $response->assertViewHas('kpis', [
            'total_income' => 0.0,
            'total_expense' => 0.0,
            'net_balance' => 0.0,
            'transaction_count' => 0,
            'overall_balance' => 0.0,
            'family_members_count' => 1,
        ]);
        $response->assertViewHas('monthly_trend', function (array $trend) {
            return $trend['has_data'] === false
                && count($trend['labels']) === 6
                && $trend['incomes'] === [0.0, 0.0, 0.0, 0.0, 0.0, 0.0]
                && $trend['expenses'] === [0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        });
        $response->assertViewHas('category_breakdown', [
            'items' => [],
            'has_data' => false,
        ]);
        $response->assertViewHas('recent_transactions', function ($transactions) {
            return $transactions->isEmpty();
        });
        $response->assertViewHas('accounts', function ($accounts) {
            return $accounts->isEmpty();
        });
    }

    public function test_dashboard_aggregates_real_transactions_and_excludes_deleted_records(): void
    {
        $family = Family::create([
            'name' => 'Metrics Family',
            'invite_code' => 'METRIC01',
        ]);

        $account = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        $walletAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Cash Wallet',
            'account_type' => 'cash',
            'initial_balance' => 0.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $activeMember = User::create([
            'family_id' => $family->id,
            'name' => 'Primary Member',
            'email' => 'primary_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        User::create([
            'family_id' => $family->id,
            'name' => 'Second Active Member',
            'email' => 'second_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'is_active' => true,
        ]);

        User::create([
            'family_id' => $family->id,
            'name' => 'Inactive Member',
            'email' => 'inactive_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'is_active' => false,
        ]);

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Salary Test',
            'type' => 'income',
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Food Test',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $transportCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Transport Test',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $currentMonthDate = Carbon::now()->startOfMonth()->addDays(2)->toDateString();
        $prevMonthDate = Carbon::now()->subMonth()->startOfMonth()->addDays(4)->toDateString();

        // Selected month income & expenses
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 5000000,
            'description' => 'Monthly Salary',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 1500000,
            'description' => 'Groceries',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $transportCat->id,
            'type' => 'expense',
            'amount' => 500000,
            'description' => 'Fuel',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        // Internal transfer (must NOT inflate income, expense, transaction_count, or overall_balance)
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'transfer_account_id' => $walletAccount->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 750000,
            'description' => 'Wallet Topup',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);

        // Previous month income (affects overall_balance & monthly_trend, not selected month KPIs)
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 1000000,
            'description' => 'Bonus',
            'transaction_date' => $prevMonthDate,
            'is_deleted' => false,
        ]);

        // Flagged is_deleted = true (must be excluded)
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 999999,
            'description' => 'Flagged Deleted Expense',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => true,
        ]);

        // Soft-deleted via deleted_at (must be excluded)
        $softDeleted = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $activeMember->id,
            'account_id' => $account->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 888888,
            'description' => 'Soft Deleted Expense',
            'transaction_date' => $currentMonthDate,
            'is_deleted' => false,
        ]);
        $softDeleted->delete();

        $response = $this->actingAs($activeMember)->get('/dashboard');

        $response->assertStatus(200);
        $response->assertViewHas('kpis', [
            'total_income' => 5000000.0,
            'total_expense' => 2000000.0,
            'net_balance' => 3000000.0,
            'transaction_count' => 3,
            'overall_balance' => 4000000.0,
            'family_members_count' => 2,
        ]);

        $response->assertViewHas('accounts', function ($accounts) use ($account, $walletAccount) {
            $bank = $accounts->firstWhere('id', $account->id);
            $wallet = $accounts->firstWhere('id', $walletAccount->id);

            return $accounts->count() === 2
                && $bank !== null
                && $wallet !== null
                && (float) $bank->live_balance === 3250000.0
                && (float) $wallet->live_balance === 750000.0;
        });

        $response->assertViewHas('category_breakdown', function (array $breakdown) {
            return $breakdown['has_data'] === true
                && count($breakdown['items']) === 2
                && $breakdown['items'][0]['name'] === 'Food Test'
                && $breakdown['items'][0]['total'] === 1500000.0
                && $breakdown['items'][0]['percentage'] === 75.0
                && $breakdown['items'][1]['name'] === 'Transport Test'
                && $breakdown['items'][1]['total'] === 500000.0
                && $breakdown['items'][1]['percentage'] === 25.0;
        });

        $response->assertViewHas('monthly_trend', function (array $trend) {
            return $trend['has_data'] === true
                && $trend['incomes'][4] === 1000000.0
                && $trend['incomes'][5] === 5000000.0
                && $trend['expenses'][5] === 2000000.0;
        });

        $response->assertViewHas('recent_transactions', function ($recent) {
            return $recent->count() === 5
                && !$recent->pluck('description')->contains('Flagged Deleted Expense')
                && !$recent->pluck('description')->contains('Soft Deleted Expense')
                && $recent->first()->relationLoaded('category')
                && $recent->first()->relationLoaded('user')
                && $recent->first()->relationLoaded('account')
                && $recent->first()->relationLoaded('transferAccount');
        });
    }

    public function test_dashboard_isolates_data_across_families(): void
    {
        $familyA = Family::create([
            'name' => 'Family Alpha',
            'invite_code' => 'ALPHA001',
        ]);
        $familyB = Family::create([
            'name' => 'Family Beta',
            'invite_code' => 'BETA0002',
        ]);

        $accountA = Account::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Bank',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        $accountB = Account::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Bank',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        $userA = User::create([
            'family_id' => $familyA->id,
            'name' => 'User Alpha',
            'email' => 'alpha_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $userB = User::create([
            'family_id' => $familyB->id,
            'name' => 'User Beta',
            'email' => 'beta_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $catA = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Expense',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Secret Expense',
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
            'amount' => 125000,
            'description' => 'Alpha Lunch',
            'transaction_date' => $today,
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 9900000,
            'description' => 'Beta Secret Purchase',
            'transaction_date' => $today,
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->get('/dashboard');

        $response->assertStatus(200);
        $response->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_expense'] === 125000.0
                && $kpis['transaction_count'] === 1
                && $kpis['family_members_count'] === 1;
        });
        $response->assertViewHas('category_breakdown', function (array $breakdown) {
            return count($breakdown['items']) === 1
                && $breakdown['items'][0]['name'] === 'Alpha Expense';
        });
        $response->assertViewHas('recent_transactions', function ($recent) {
            return $recent->count() === 1
                && $recent->first()->description === 'Alpha Lunch';
        });
    }

    public function test_dashboard_filters_by_month_query_parameter_and_falls_back_on_invalid_month(): void
    {
        $family = Family::create([
            'name' => 'Filter Family',
            'invite_code' => 'FILTER01',
        ]);

        $account = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => 'Filter User',
            'email' => 'filter_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cat = Category::create([
            'family_id' => $family->id,
            'name' => 'Utilities',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $targetMonth = Carbon::now()->subMonths(2)->startOfMonth();
        $targetMonthParam = $targetMonth->format('Y-m');

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $cat->id,
            'type' => 'expense',
            'amount' => 350000,
            'description' => 'Historical Electric Bill',
            'transaction_date' => $targetMonth->copy()->addDays(5)->toDateString(),
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $cat->id,
            'type' => 'expense',
            'amount' => 100000,
            'description' => 'Current Electric Bill',
            'transaction_date' => Carbon::now()->startOfMonth()->toDateString(),
            'is_deleted' => false,
        ]);

        // Valid historical month filter
        $filteredResponse = $this->actingAs($user)->get('/dashboard?month=' . $targetMonthParam);
        $filteredResponse->assertStatus(200);
        $filteredResponse->assertViewHas('selected_month', $targetMonthParam);
        $filteredResponse->assertViewHas('month_label', $targetMonth->format('F Y'));
        $filteredResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_expense'] === 350000.0
                && $kpis['overall_balance'] === -450000.0
                && $kpis['transaction_count'] === 1;
        });

        // Invalid month parameter falls back to current month
        $fallbackResponse = $this->actingAs($user)->get('/dashboard?month=invalid-99');
        $fallbackResponse->assertStatus(200);
        $fallbackResponse->assertViewHas('selected_month', Carbon::now()->format('Y-m'));
        $fallbackResponse->assertViewHas('kpis', function (array $kpis) {
            return $kpis['total_expense'] === 100000.0;
        });
    }

    public function test_dashboard_service_handles_user_without_family_safely(): void
    {
        $userWithoutFamily = new User([
            'family_id' => null,
            'name' => 'No Family User',
            'email' => 'nofam@example.com',
            'role' => 'member',
            'is_active' => true,
        ]);

        /** @var DashboardService $service */
        $service = app(DashboardService::class);
        $data = $service->getDashboardData($userWithoutFamily);

        $this->assertSame(0.0, $data['kpis']['total_income']);
        $this->assertSame(0.0, $data['kpis']['total_expense']);
        $this->assertSame(0, $data['kpis']['family_members_count']);
        $this->assertFalse($data['monthly_trend']['has_data']);
        $this->assertFalse($data['category_breakdown']['has_data']);
        $this->assertTrue($data['recent_transactions']->isEmpty());
        $this->assertTrue($data['accounts']->isEmpty());
    }
}
