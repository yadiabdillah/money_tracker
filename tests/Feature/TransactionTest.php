<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use DatabaseTransactions;

    private function createFamilyWithUser(string $familyName, string $inviteCode, string $emailPrefix = 'user'): array
    {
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
            'initial_balance' => 0.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [$family, $user, $account];
    }

    public function test_guest_is_redirected_to_login_from_transactions(): void
    {
        $response = $this->get('/transactions');

        $response->assertRedirect('/login');
    }

    public function test_index_lists_only_own_family_and_excludes_deleted_transactions(): void
    {
        [$familyA, $userA, $accountA] = $this->createFamilyWithUser('Family Alpha', 'TXALP001', 'alpha');
        [$familyB, $userB, $accountB] = $this->createFamilyWithUser('Family Beta', 'TXBET002', 'beta');

        $catA = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Food',
            'type' => 'expense',
            'is_active' => true,
        ]);

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $accountA->id,
            'category_id' => $catA->id,
            'type' => 'expense',
            'amount' => 75000,
            'description' => 'Active Alpha Expense',
            'transaction_date' => '2026-03-15',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $accountA->id,
            'category_id' => $catA->id,
            'type' => 'expense',
            'amount' => 50000,
            'description' => 'Flagged Deleted Expense',
            'transaction_date' => '2026-03-14',
            'is_deleted' => true,
        ]);

        $softDeleted = Transaction::create([
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $accountA->id,
            'category_id' => $catA->id,
            'type' => 'expense',
            'amount' => 25000,
            'description' => 'Soft Deleted Expense',
            'transaction_date' => '2026-03-13',
            'is_deleted' => false,
        ]);
        $softDeleted->delete();

        Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 900000,
            'description' => 'Beta Private Expense',
            'transaction_date' => '2026-03-15',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->get('/transactions');

        $response->assertStatus(200);
        $response->assertViewIs('transactions.index');
        $response->assertViewHas('transactions', function (LengthAwarePaginator $transactions) {
            return $transactions->total() === 1
                && $transactions->first()->description === 'Active Alpha Expense';
        });
        $response->assertViewHas('summary', [
            'total_income' => 0.0,
            'total_expense' => 75000.0,
            'net_balance' => -75000.0,
            'total_count' => 1,
        ]);
    }

    public function test_index_filters_by_type_category_date_range_and_search(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Filter Ledger Family', 'TXFIL001', 'filter');

        $salaryCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Monthly Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Dining Out',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $utilityCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Utilities',
            'type' => 'expense',
            'is_active' => true,
        ]);

        // 25 matching records to verify pagination = 20 per page
        for ($i = 1; $i <= 25; $i++) {
            Transaction::create([
                'family_id' => $family->id,
                'user_id' => $user->id,
                'account_id' => $account->id,
                'category_id' => $foodCat->id,
                'type' => 'expense',
                'amount' => 10000,
                'description' => 'Coffee Lunch #' . $i,
                'transaction_date' => '2026-02-15',
                'is_deleted' => false,
            ]);
        }

        // Non-matching records by date, type, category, and search
        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 20000,
            'description' => 'Coffee Outside Range',
            'transaction_date' => '2026-01-10',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $utilityCat->id,
            'type' => 'expense',
            'amount' => 300000,
            'description' => 'Internet Bill',
            'transaction_date' => '2026-02-15',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $salaryCat->id,
            'type' => 'income',
            'amount' => 5000000,
            'description' => 'Coffee Bonus Income',
            'transaction_date' => '2026-02-15',
            'is_deleted' => false,
        ]);

        $query = http_build_query([
            'type' => 'expense',
            'category_id' => $foodCat->id,
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
            'search' => 'Coffee',
        ]);

        $response = $this->actingAs($user)->get('/transactions?' . $query);

        $response->assertStatus(200);
        $response->assertViewHas('transactions', function (LengthAwarePaginator $transactions) {
            return $transactions->perPage() === 20
                && $transactions->count() === 20
                && $transactions->total() === 25;
        });
        $response->assertViewHas('summary', [
            'total_income' => 0.0,
            'total_expense' => 250000.0,
            'net_balance' => -250000.0,
            'total_count' => 25,
        ]);
    }

    public function test_user_can_create_transaction_with_valid_category_and_account(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Create Family', 'TXCRE001', 'creator');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Groceries',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post('/transactions', [
            'account_id' => $account->id,
            'type' => 'expense',
            'category_id' => $category->id,
            'amount' => '150000.50',
            'transaction_date' => '2026-03-10',
            'description' => 'Supermarket weekly shopping',
        ]);

        $response->assertRedirect(route('transactions.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => '150000.50',
            'description' => 'Supermarket weekly shopping',
            'is_deleted' => 0,
        ]);
    }

    public function test_store_rejects_cross_family_or_mismatched_type_category_and_invalid_account(): void
    {
        [$familyA, $userA, $accountA] = $this->createFamilyWithUser('Store Alpha', 'TXSTA001', 'storea');
        [$familyB, , $accountB] = $this->createFamilyWithUser('Store Beta', 'TXSTB002', 'storeb');

        $inactiveAccount = Account::create([
            'family_id' => $familyA->id,
            'name' => 'Inactive Wallet',
            'account_type' => 'ewallet',
            'initial_balance' => 0,
            'is_default' => false,
            'is_active' => false,
        ]);

        $otherFamilyCat = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Only Category',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $expenseCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Expense Category',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $incomeCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Income Category',
            'type' => 'income',
            'is_active' => true,
        ]);

        // Cross-family category rejected
        $crossResponse = $this->actingAs($userA)
            ->from('/transactions')
            ->post('/transactions', [
                'account_id' => $accountA->id,
                'type' => 'expense',
                'category_id' => $otherFamilyCat->id,
                'amount' => 50000,
                'transaction_date' => '2026-03-10',
                'description' => 'Cross family attempt',
            ]);

        $crossResponse->assertRedirect('/transactions');
        $crossResponse->assertSessionHasErrors('category_id');

        // Mismatched type category rejected
        $mismatchResponse = $this->actingAs($userA)
            ->from('/transactions')
            ->post('/transactions', [
                'account_id' => $accountA->id,
                'type' => 'expense',
                'category_id' => $incomeCat->id,
                'amount' => 50000,
                'transaction_date' => '2026-03-10',
                'description' => 'Mismatched type attempt',
            ]);

        $mismatchResponse->assertRedirect('/transactions');
        $mismatchResponse->assertSessionHasErrors('category_id');

        // Cross-family account rejected
        $crossAccountResponse = $this->actingAs($userA)
            ->from('/transactions')
            ->post('/transactions', [
                'account_id' => $accountB->id,
                'type' => 'expense',
                'category_id' => $expenseCat->id,
                'amount' => 50000,
                'transaction_date' => '2026-03-10',
                'description' => 'Cross family account attempt',
            ]);
        $crossAccountResponse->assertSessionHasErrors('account_id');

        // Inactive account rejected
        $inactiveAccountResponse = $this->actingAs($userA)
            ->from('/transactions')
            ->post('/transactions', [
                'account_id' => $inactiveAccount->id,
                'type' => 'expense',
                'category_id' => $expenseCat->id,
                'amount' => 50000,
                'transaction_date' => '2026-03-10',
                'description' => 'Inactive account attempt',
            ]);
        $inactiveAccountResponse->assertSessionHasErrors('account_id');

        $this->assertDatabaseMissing('transactions', [
            'family_id' => $familyA->id,
            'description' => 'Cross family attempt',
        ]);
        $this->assertDatabaseMissing('transactions', [
            'family_id' => $familyA->id,
            'description' => 'Mismatched type attempt',
        ]);
    }

    public function test_user_can_update_own_family_transaction(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Update Family', 'TXUPD001', 'updater');

        $secondAccount = Account::create([
            'family_id' => $family->id,
            'name' => 'Cash Wallet',
            'account_type' => 'cash',
            'initial_balance' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);

        $expenseCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Transport',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $incomeCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Refund',
            'type' => 'income',
            'is_active' => true,
        ]);

        $transaction = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $expenseCat->id,
            'type' => 'expense',
            'amount' => 45000,
            'description' => 'Old Ride',
            'transaction_date' => '2026-03-01',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($user)
            ->from('/transactions')
            ->put('/transactions/' . $transaction->id, [
                'account_id' => $secondAccount->id,
                'type' => 'income',
                'category_id' => $incomeCat->id,
                'amount' => 95000,
                'transaction_date' => '2026-03-05',
                'description' => 'Ride Refunded',
            ]);

        $response->assertRedirect('/transactions');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'account_id' => $secondAccount->id,
            'type' => 'income',
            'category_id' => $incomeCat->id,
            'amount' => '95000.00',
            'description' => 'Ride Refunded',
        ]);
    }

    public function test_user_cannot_update_other_family_transaction(): void
    {
        [$familyA, $userA, $accountA] = $this->createFamilyWithUser('Own Family', 'TXOWN001', 'own');
        [$familyB, $userB, $accountB] = $this->createFamilyWithUser('Other Family', 'TXOTH002', 'other');

        $catA = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Own Cat',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Other Cat',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $otherTransaction = Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 120000,
            'description' => 'Protected Record',
            'transaction_date' => '2026-03-02',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->put('/transactions/' . $otherTransaction->id, [
            'account_id' => $accountA->id,
            'type' => 'expense',
            'category_id' => $catA->id,
            'amount' => 1000,
            'transaction_date' => '2026-03-02',
            'description' => 'Tampered Record',
        ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('transactions', [
            'id' => $otherTransaction->id,
            'description' => 'Protected Record',
            'amount' => '120000.00',
        ]);
    }

    public function test_user_can_soft_delete_own_family_transaction(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Delete Family', 'TXDEL001', 'deleter');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Snacks',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $transaction = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 30000,
            'description' => 'To Be Deleted',
            'transaction_date' => '2026-03-08',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($user)
            ->from('/transactions')
            ->delete('/transactions/' . $transaction->id);

        $response->assertRedirect('/transactions');
        $response->assertSessionHas('success');

        $fresh = Transaction::withTrashed()->find($transaction->id);
        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->is_deleted);
        $this->assertNotNull($fresh->deleted_at);
    }

    public function test_user_cannot_delete_other_family_transaction(): void
    {
        [, $userA] = $this->createFamilyWithUser('Delete Alpha', 'TXDLA001', 'dela');
        [$familyB, $userB, $accountB] = $this->createFamilyWithUser('Delete Beta', 'TXDLB002', 'delb');

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Cat',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $otherTransaction = Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 65000,
            'description' => 'Cannot Delete This',
            'transaction_date' => '2026-03-09',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($userA)->delete('/transactions/' . $otherTransaction->id);

        $response->assertForbidden();

        $fresh = Transaction::find($otherTransaction->id);
        $this->assertNotNull($fresh);
        $this->assertFalse($fresh->is_deleted);
        $this->assertNull($fresh->deleted_at);
    }

    public function test_index_filters_by_account_id_and_transfer_type_and_blocks_transfer_edit(): void
    {
        [$family, $user, $bank] = $this->createFamilyWithUser('Transfer Filter Family', 'TXTRF001', 'txtrf');

        $wallet = Account::create([
            'family_id' => $family->id,
            'name' => 'GoPay',
            'account_type' => 'ewallet',
            'initial_balance' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);

        $foodCat = Category::create([
            'family_id' => $family->id,
            'name' => 'Lunch',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $transfer = Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bank->id,
            'transfer_account_id' => $wallet->id,
            'category_id' => null,
            'type' => 'transfer',
            'amount' => 250000,
            'description' => 'Top Up GoPay',
            'transaction_date' => '2026-03-11',
            'is_deleted' => false,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $bank->id,
            'category_id' => $foodCat->id,
            'type' => 'expense',
            'amount' => 40000,
            'description' => 'Bank Meal',
            'transaction_date' => '2026-03-11',
            'is_deleted' => false,
        ]);

        // Filter by wallet account_id (matches transfer_account_id)
        $byAccount = $this->actingAs($user)->get('/transactions?account_id=' . $wallet->id);
        $byAccount->assertStatus(200);
        $byAccount->assertViewHas('transactions', function (LengthAwarePaginator $transactions) use ($transfer): bool {
            return $transactions->total() === 1 && $transactions->first()->id === $transfer->id;
        });

        // Filter by type=transfer
        $byType = $this->actingAs($user)->get('/transactions?type=transfer');
        $byType->assertStatus(200);
        $byType->assertViewHas('transactions', function (LengthAwarePaginator $transactions) use ($transfer): bool {
            return $transactions->total() === 1 && $transactions->first()->id === $transfer->id;
        });

        // Updating a transfer directly is rejected with 422
        $editTransfer = $this->actingAs($user)->put('/transactions/' . $transfer->id, [
            'account_id' => $bank->id,
            'type' => 'expense',
            'category_id' => $foodCat->id,
            'amount' => 10000,
            'transaction_date' => '2026-03-11',
            'description' => 'Attempt to convert transfer',
        ]);
        $editTransfer->assertStatus(422);
    }
}
