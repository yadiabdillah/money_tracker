<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family, admin user, and default Main Bank Account.
     *
     * @return array{0: Family, 1: User, 2: Account}
     */
    private function createFamilyWithUserAndAccount(
        string $familyName,
        string $inviteCode,
        string $emailPrefix = 'user',
        float $initialBalance = 0.0
    ): array {
        $family = Family::create([
            'name' => $familyName,
            'invite_code' => $inviteCode,
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => $familyName . ' Member',
            'email' => $emailPrefix . '_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $account = Account::create([
            'family_id' => $family->id,
            'name' => 'Main Bank Account',
            'account_type' => 'bank',
            'account_number' => '1234567890',
            'initial_balance' => $initialBalance,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [$family, $user, $account];
    }

    public function test_guest_is_redirected_to_login_from_accounts(): void
    {
        $response = $this->get('/accounts');

        $response->assertRedirect('/login');
    }

    public function test_index_lists_own_family_accounts_with_live_balances_and_filters(): void
    {
        [$familyA, $userA, $mainBank] = $this->createFamilyWithUserAndAccount('Alpha Family', 'ACCALP01', 'alpha', 1000000.00);
        [$familyB, , $otherBank] = $this->createFamilyWithUserAndAccount('Beta Family', 'ACCBET02', 'beta', 5000000.00);

        $gopay = Account::create([
            'family_id' => $familyA->id,
            'name' => 'GoPay Wallet',
            'account_type' => 'ewallet',
            'account_number' => '08123456789',
            'initial_balance' => 250000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $cash = Account::create([
            'family_id' => $familyA->id,
            'name' => 'Petty Cash',
            'account_type' => 'cash',
            'initial_balance' => 100000.00,
            'is_default' => false,
            'is_active' => false,
        ]);

        $incomeCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        $expenseCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Groceries',
            'type' => 'expense',
            'is_active' => true,
        ]);

        // Main Bank: 1,000,000 + 500,000 (income) - 150,000 (expense) - 200,000 (transfer out) = 1,150,000
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $mainBank->id,
            'category_id' => $incomeCat->id,
            'type' => 'income',
            'amount' => 500000,
            'transaction_date' => '2026-03-01',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $mainBank->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 150000,
            'transaction_date' => '2026-03-02',
            'is_deleted' => false,
        ]);

        // Transfer Main Bank -> GoPay (200,000)
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $mainBank->id,
            'transfer_account_id' => $gopay->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 200000,
            'transaction_date' => '2026-03-03',
            'is_deleted' => false,
        ]);

        // Deleted transaction must be ignored
        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $mainBank->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 999999,
            'transaction_date' => '2026-03-04',
            'is_deleted' => true,
        ]);

        $response = $this->actingAs($userA)->get('/accounts');
        $response->assertStatus(200);
        $response->assertViewIs('accounts.index');
        $response->assertViewHas('accounts', function (Collection $accounts) use ($mainBank, $gopay, $cash, $otherBank): bool {
            $main = $accounts->firstWhere('id', $mainBank->id);
            $wallet = $accounts->firstWhere('id', $gopay->id);
            $petty = $accounts->firstWhere('id', $cash->id);

            return $main !== null
                && $wallet !== null
                && $petty !== null
                && !$accounts->contains('id', $otherBank->id)
                && (float) $main->live_balance === 1150000.0
                && (int) $main->transactions_count === 3
                && (float) $wallet->live_balance === 450000.0
                && (int) $wallet->transactions_count === 1
                && (float) $petty->live_balance === 100000.0;
        });

        $response->assertViewHas('summary', [
            'total_accounts' => 3,
            'active_accounts' => 2,
            'total_balance' => 1700000.0,
            'default_account_name' => 'Main Bank Account',
        ]);

        // Filter by account_type=ewallet
        $typeFiltered = $this->actingAs($userA)->get('/accounts?account_type=ewallet');
        $typeFiltered->assertStatus(200);
        $typeFiltered->assertViewHas('accounts', function (Collection $accounts) use ($gopay): bool {
            return $accounts->count() === 1 && $accounts->first()->id === $gopay->id;
        });

        // Filter by status=inactive
        $statusFiltered = $this->actingAs($userA)->get('/accounts?status=inactive');
        $statusFiltered->assertStatus(200);
        $statusFiltered->assertViewHas('accounts', function (Collection $accounts) use ($cash): bool {
            return $accounts->count() === 1 && $accounts->first()->id === $cash->id;
        });

        // Filter by search
        $searchFiltered = $this->actingAs($userA)->get('/accounts?search=GoPay');
        $searchFiltered->assertStatus(200);
        $searchFiltered->assertViewHas('accounts', function (Collection $accounts) use ($gopay): bool {
            return $accounts->count() === 1 && $accounts->first()->id === $gopay->id;
        });
    }

    public function test_user_can_create_and_update_account_with_case_insensitive_unique_name(): void
    {
        [$family, $user, $defaultAccount] = $this->createFamilyWithUserAndAccount('Crud Family', 'ACCCR001', 'crud');

        $createResponse = $this->actingAs($user)->post('/accounts', [
            'name' => 'OVO Wallet',
            'account_type' => 'ewallet',
            'account_number' => '0811112222',
            'initial_balance' => '500000.00',
            'is_default' => '0',
            'is_active' => '1',
        ]);

        $createResponse->assertRedirect(route('accounts.index'));
        $createResponse->assertSessionHas('success');

        $this->assertDatabaseHas('accounts', [
            'family_id' => $family->id,
            'name' => 'OVO Wallet',
            'account_type' => 'ewallet',
            'account_number' => '0811112222',
            'initial_balance' => '500000.00',
            'is_default' => 0,
            'is_active' => 1,
        ]);

        // Duplicate name (case-insensitive) fails validation
        $dupResponse = $this->actingAs($user)
            ->from('/accounts')
            ->post('/accounts', [
                'name' => 'ovo wallet',
                'account_type' => 'cash',
                'initial_balance' => '10000',
            ]);
        $dupResponse->assertRedirect('/accounts');
        $dupResponse->assertSessionHasErrors(['name']);

        $ovo = Account::where('family_id', $family->id)->where('name', 'OVO Wallet')->firstOrFail();

        // Update and promote OVO Wallet to default
        $updateResponse = $this->actingAs($user)
            ->from('/accounts')
            ->put('/accounts/' . $ovo->id, [
                'name' => 'OVO Premier',
                'account_type' => 'ewallet',
                'account_number' => '0899998888',
                'initial_balance' => '750000.00',
                'is_default' => '1',
                'is_active' => '1',
            ]);

        $updateResponse->assertRedirect('/accounts');
        $updateResponse->assertSessionHas('success');

        $this->assertDatabaseHas('accounts', [
            'id' => $ovo->id,
            'name' => 'OVO Premier',
            'is_default' => 1,
        ]);
        $this->assertDatabaseHas('accounts', [
            'id' => $defaultAccount->id,
            'is_default' => 0,
        ]);
    }

    public function test_default_account_cannot_be_deactivated_or_deleted(): void
    {
        [$family, $user, $defaultAccount] = $this->createFamilyWithUserAndAccount('Guard Family', 'ACCGRD01', 'guard');

        $toggleResponse = $this->actingAs($user)
            ->from('/accounts')
            ->patch('/accounts/' . $defaultAccount->id . '/toggle');

        $toggleResponse->assertRedirect('/accounts');
        $toggleResponse->assertSessionHas('error');
        $this->assertDatabaseHas('accounts', [
            'id' => $defaultAccount->id,
            'is_active' => 1,
        ]);

        $deleteResponse = $this->actingAs($user)
            ->from('/accounts')
            ->delete('/accounts/' . $defaultAccount->id);

        $deleteResponse->assertRedirect('/accounts');
        $deleteResponse->assertSessionHas('error');
        $this->assertDatabaseHas('accounts', [
            'id' => $defaultAccount->id,
        ]);
    }

    public function test_non_default_account_with_transactions_cannot_be_deleted_but_unused_can(): void
    {
        [$family, $user, $defaultAccount] = $this->createFamilyWithUserAndAccount('Delete Guard Family', 'ACCDEL01', 'delguard');

        $usedWallet = Account::create([
            'family_id' => $family->id,
            'name' => 'Used Wallet',
            'account_type' => 'ewallet',
            'initial_balance' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);

        $unusedWallet = Account::create([
            'family_id' => $family->id,
            'name' => 'Unused Wallet',
            'account_type' => 'cash',
            'initial_balance' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);

        $softDeletedTransfer = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $defaultAccount->id,
            'transfer_account_id' => $usedWallet->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 50000,
            'transaction_date' => '2026-03-10',
            'is_deleted' => true,
        ]);
        $softDeletedTransfer->delete();

        $blockedDelete = $this->actingAs($user)
            ->from('/accounts')
            ->delete('/accounts/' . $usedWallet->id);

        $blockedDelete->assertRedirect('/accounts');
        $blockedDelete->assertSessionHas('error');
        $this->assertDatabaseHas('accounts', ['id' => $usedWallet->id]);

        // Can toggle non-default account
        $toggleResponse = $this->actingAs($user)
            ->from('/accounts')
            ->patch('/accounts/' . $usedWallet->id . '/toggle');
        $toggleResponse->assertSessionHas('success');
        $this->assertDatabaseHas('accounts', ['id' => $usedWallet->id, 'is_active' => 0]);

        // Unused non-default account can be deleted
        $allowedDelete = $this->actingAs($user)
            ->from('/accounts')
            ->delete('/accounts/' . $unusedWallet->id);
        $allowedDelete->assertRedirect('/accounts');
        $allowedDelete->assertSessionHas('success');
        $this->assertDatabaseMissing('accounts', ['id' => $unusedWallet->id]);
    }

    public function test_cross_family_account_mutations_are_forbidden(): void
    {
        [, $userA] = $this->createFamilyWithUserAndAccount('Family A', 'ACCCFA01', 'cfaa');
        [, , $accountB] = $this->createFamilyWithUserAndAccount('Family B', 'ACCCFB02', 'cfbb');

        $this->actingAs($userA)->put('/accounts/' . $accountB->id, [
            'name' => 'Hijacked',
            'account_type' => 'bank',
            'initial_balance' => '0',
        ])->assertForbidden();

        $this->actingAs($userA)->patch('/accounts/' . $accountB->id . '/toggle')->assertForbidden();
        $this->actingAs($userA)->delete('/accounts/' . $accountB->id)->assertForbidden();
    }

    public function test_transfer_updates_account_balances_and_is_neutral_on_dashboard_and_transaction_summary(): void
    {
        [$family, $user, $bank] = $this->createFamilyWithUserAndAccount('Transfer Family', 'ACCTRF01', 'trf', 2000000.00);

        $wallet = Account::create([
            'family_id' => $family->id,
            'name' => 'Cash Wallet',
            'account_type' => 'cash',
            'initial_balance' => 300000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $inactiveAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Closed Bank',
            'account_type' => 'bank',
            'initial_balance' => 0.00,
            'is_default' => false,
            'is_active' => false,
        ]);

        [, , $otherFamilyAccount] = $this->createFamilyWithUserAndAccount('Other Transfer Family', 'ACCTRF02', 'trfb');

        $incomeCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Paycheck',
            'type' => 'income',
            'is_active' => true,
        ]);

        $today = Carbon::now()->toDateString();

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bank->id,
            'category_id' => $incomeCat->id,
            'type' => 'income',
            'amount' => 1000000,
            'description' => 'Monthly Income',
            'transaction_date' => $today,
            'is_deleted' => false,
        ]);

        // Reject same-account transfer
        $sameResponse = $this->actingAs($user)
            ->from('/accounts')
            ->post('/accounts/transfer', [
                'from_account_id' => $bank->id,
                'to_account_id' => $bank->id,
                'amount' => 100000,
                'transaction_date' => $today,
            ]);
        $sameResponse->assertSessionHasErrors(['to_account_id']);

        // Reject inactive or cross-family account in transfer
        $inactiveResponse = $this->actingAs($user)
            ->from('/accounts')
            ->post('/accounts/transfer', [
                'from_account_id' => $bank->id,
                'to_account_id' => $inactiveAccount->id,
                'amount' => 100000,
                'transaction_date' => $today,
            ]);
        $inactiveResponse->assertSessionHasErrors(['to_account_id']);

        $crossResponse = $this->actingAs($user)
            ->from('/accounts')
            ->post('/accounts/transfer', [
                'from_account_id' => $bank->id,
                'to_account_id' => $otherFamilyAccount->id,
                'amount' => 100000,
                'transaction_date' => $today,
            ]);
        $crossResponse->assertSessionHasErrors(['to_account_id']);

        // Perform valid transfer: 400,000 from Bank -> Cash Wallet
        $transferResponse = $this->actingAs($user)
            ->from('/accounts')
            ->post('/accounts/transfer', [
                'from_account_id' => $bank->id,
                'to_account_id' => $wallet->id,
                'amount' => '400000.00',
                'transaction_date' => $today,
                'description' => 'ATM Withdrawal',
            ]);
        $transferResponse->assertRedirect('/accounts');
        $transferResponse->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'account_id' => $bank->id,
            'transfer_account_id' => $wallet->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => '400000.00',
            'description' => 'ATM Withdrawal',
        ]);

        // Verify live balances via accounts page
        $accountsIndex = $this->actingAs($user)->get('/accounts');
        $accountsIndex->assertViewHas('accounts', function (Collection $accounts) use ($bank, $wallet): bool {
            $bankRow = $accounts->firstWhere('id', $bank->id);
            $walletRow = $accounts->firstWhere('id', $wallet->id);

            // Bank: 2,000,000 + 1,000,000 - 400,000 = 2,600,000
            // Wallet: 300,000 + 400,000 = 700,000
            return $bankRow !== null
                && $walletRow !== null
                && (float) $bankRow->live_balance === 2600000.0
                && (float) $walletRow->live_balance === 700000.0;
        });

        // Verify DashboardService excludes transfer from income/expense/tx_count while overall_balance equals sum of live balances
        /** @var DashboardService $dashboardService */
        $dashboardService = app(DashboardService::class);
        $dashboardData = $dashboardService->getDashboardData($user);

        $this->assertSame(1000000.0, $dashboardData['kpis']['total_income']);
        $this->assertSame(0.0, $dashboardData['kpis']['total_expense']);
        $this->assertSame(1000000.0, $dashboardData['kpis']['net_balance']);
        $this->assertSame(1, $dashboardData['kpis']['transaction_count']);
        // Initial balances (2,000,000 + 300,000) + 1,000,000 = 3,300,000
        $this->assertSame(3300000.0, $dashboardData['kpis']['overall_balance']);
        $this->assertSame(2, $dashboardData['recent_transactions']->count());
        $this->assertTrue($dashboardData['recent_transactions']->contains('type', 'transfer'));

        // Verify TransactionService filtered summary excludes transfer from income/expense
        /** @var TransactionService $transactionService */
        $transactionService = app(TransactionService::class);
        $summary = $transactionService->getFilteredSummary($user, []);
        $this->assertSame(1000000.0, $summary['total_income']);
        $this->assertSame(0.0, $summary['total_expense']);
        $this->assertSame(1000000.0, $summary['net_balance']);
    }
}
