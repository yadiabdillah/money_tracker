<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family, user, default account, and active Bearer token.
     *
     * @return array{0: Family, 1: User, 2: Account, 3: string}
     */
    private function createApiTenant(string $prefix = 'alpha'): array
    {
        $family = Family::create([
            'name' => ucfirst($prefix) . ' Family',
            'invite_code' => Family::generateInviteCode(),
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => ucfirst($prefix) . ' User',
            'email' => $prefix . '_' . uniqid('', true) . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $account = Account::create([
            'family_id' => $family->id,
            'name' => ucfirst($prefix) . ' Bank',
            'account_type' => 'bank',
            'initial_balance' => 1000000.00,
            'is_default' => true,
            'is_active' => true,
        ]);

        $plainToken = Str::random(64);
        ApiToken::create([
            'user_id' => $user->id,
            'name' => ucfirst($prefix) . ' API Token',
            'token_hash' => hash('sha256', $plainToken),
        ]);

        return [$family, $user, $account, $plainToken];
    }

    public function test_unauthenticated_invalid_expired_and_inactive_tokens_return_401(): void
    {
        $this->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);

        $this->withToken('invalid-bearer-token')
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);

        [, $user] = $this->createApiTenant('expired');
        $expiredPlain = Str::random(64);
        ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Expired Token',
            'token_hash' => hash('sha256', $expiredPlain),
            'expires_at' => now()->subMinute(),
        ]);

        $this->withToken($expiredPlain)
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);

        $user->update(['is_active' => false]);
        $activePlain = Str::random(64);
        ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Inactive User Token',
            'token_hash' => hash('sha256', $activePlain),
        ]);

        $this->withToken($activePlain)
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_authenticated_user_can_fetch_me_accounts_and_categories(): void
    {
        [$familyA, $userA, $accountA, $tokenA] = $this->createApiTenant('alpha');
        [$familyB, , $accountB] = $this->createApiTenant('beta');

        $expenseCategory = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Groceries',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $incomeCategory = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Private Expense',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $meResponse = $this->withToken($tokenA)->getJson('/api/v1/me');
        $meResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'data'])
            ->assertSee($userA->email)
            ->assertSee($familyA->name);

        $tokenRecord = ApiToken::where('token_hash', hash('sha256', $tokenA))->first();
        $this->assertNotNull($tokenRecord?->last_used_at);

        $accountsResponse = $this->withToken($tokenA)->getJson('/api/v1/accounts');
        $accountsResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee($accountA->name)
            ->assertSee('live_balance')
            ->assertDontSee($accountB->name);

        $categoriesResponse = $this->withToken($tokenA)->getJson('/api/v1/categories?type=expense');
        $categoriesResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee($expenseCategory->name)
            ->assertDontSee($incomeCategory->name)
            ->assertDontSee('Beta Private Expense');
    }

    public function test_user_can_crud_transactions_with_strict_family_isolation(): void
    {
        [$familyA, $userA, $accountA, $tokenA] = $this->createApiTenant('alpha');
        [$familyB, $userB, $accountB] = $this->createApiTenant('beta');

        $catA = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Dining',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $catB = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Dining',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $otherTx = Transaction::create([
            'family_id' => $familyB->id,
            'user_id' => $userB->id,
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'type' => 'expense',
            'amount' => 50000,
            'description' => 'Beta Secret Expense',
            'transaction_date' => now()->toDateString(),
        ]);

        $storeResponse = $this->withToken($tokenA)->postJson('/api/v1/transactions', [
            'account_id' => $accountA->id,
            'type' => 'expense',
            'category_id' => $catA->id,
            'amount' => 75000,
            'transaction_date' => now()->toDateString(),
            'description' => 'API Coffee',
        ]);

        $storeResponse->assertStatus(201)
            ->assertJsonPath('success', true);

        $createdTx = Transaction::where('family_id', $familyA->id)
            ->where('description', 'API Coffee')
            ->firstOrFail();

        $indexResponse = $this->withToken($tokenA)->getJson('/api/v1/transactions');
        $indexResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data',
                'meta' => [
                    'pagination' => ['page', 'per_page', 'total', 'last_page'],
                ],
            ])
            ->assertSee('API Coffee')
            ->assertDontSee('Beta Secret Expense');

        $showOwnResponse = $this->withToken($tokenA)->getJson('/api/v1/transactions/' . $createdTx->id);
        $showOwnResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertSee('API Coffee');

        $showOtherResponse = $this->withToken($tokenA)->getJson('/api/v1/transactions/' . $otherTx->id);
        $this->assertContains($showOtherResponse->status(), [403, 404]);

        $updateResponse = $this->withToken($tokenA)->putJson('/api/v1/transactions/' . $createdTx->id, [
            'account_id' => $accountA->id,
            'type' => 'expense',
            'category_id' => $catA->id,
            'amount' => 95000,
            'transaction_date' => now()->toDateString(),
            'description' => 'API Coffee Updated',
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('transactions', [
            'id' => $createdTx->id,
            'amount' => 95000.00,
            'description' => 'API Coffee Updated',
        ]);

        $deleteResponse = $this->withToken($tokenA)->deleteJson('/api/v1/transactions/' . $createdTx->id);
        $deleteResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('transactions', [
            'id' => $createdTx->id,
            'is_deleted' => true,
        ]);
    }

    public function test_transaction_validation_and_cross_family_references_return_422_envelope(): void
    {
        [$familyA, , $accountA, $tokenA] = $this->createApiTenant('alpha');
        [, , $accountB] = $this->createApiTenant('beta');

        $incomeCategory = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Bonus',
            'type' => 'income',
            'is_active' => true,
        ]);

        $response = $this->withToken($tokenA)->postJson('/api/v1/transactions', [
            'account_id' => $accountB->id,
            'type' => 'expense',
            'category_id' => $incomeCategory->id,
            'amount' => 0,
            'transaction_date' => 'not-a-date',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure([
                'success',
                'error' => ['code', 'message', 'details'],
            ]);
    }

    public function test_user_can_transfer_funds_and_fetch_monthly_summary(): void
    {
        [$familyA, $userA, $accountA1, $tokenA] = $this->createApiTenant('alpha');

        $accountA2 = Account::create([
            'family_id' => $familyA->id,
            'name' => 'GoPay Wallet',
            'account_type' => 'ewallet',
            'initial_balance' => 100000.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        $transferResponse = $this->withToken($tokenA)->postJson('/api/v1/accounts/transfer', [
            'from_account_id' => $accountA1->id,
            'to_account_id' => $accountA2->id,
            'amount' => 250000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Top up GoPay',
        ]);

        $transferResponse->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $familyA->id,
            'user_id' => $userA->id,
            'account_id' => $accountA1->id,
            'transfer_account_id' => $accountA2->id,
            'type' => 'transfer',
            'amount' => 250000.00,
        ]);

        $sameAccountResponse = $this->withToken($tokenA)->postJson('/api/v1/accounts/transfer', [
            'from_account_id' => $accountA1->id,
            'to_account_id' => $accountA1->id,
            'amount' => 10000,
            'transaction_date' => now()->toDateString(),
        ]);

        $sameAccountResponse->assertStatus(422)
            ->assertJsonPath('success', false);

        $month = now()->format('Y-m');
        $summaryResponse = $this->withToken($tokenA)->getJson('/api/v1/summary/monthly?month=' . $month);

        $summaryResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'data']);
    }
}
