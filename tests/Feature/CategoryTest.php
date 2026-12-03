<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Family;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family and admin user for testing.
     *
     * @return array{0: Family, 1: User}
     */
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

    public function test_guest_is_redirected_to_login_from_categories(): void
    {
        $response = $this->get('/categories');

        $response->assertRedirect('/login');
    }

    public function test_index_displays_system_and_own_family_categories_only(): void
    {
        [$familyA, $userA] = $this->createFamilyWithUser('Family Alpha', 'CATALP01', 'alpha');
        [$familyB, $userB] = $this->createFamilyWithUser('Family Beta', 'CATBET02', 'beta');

        $systemCat = Category::create([
            'family_id' => null,
            'name' => 'Global Test Expense',
            'type' => 'expense',
            'icon' => 'bi-tag',
            'color' => '#64748b',
            'is_active' => true,
        ]);

        $ownActiveCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Groceries',
            'type' => 'expense',
            'icon' => 'bi-cart',
            'color' => '#3b82f6',
            'is_active' => true,
        ]);

        $ownInactiveIncomeCat = Category::create([
            'family_id' => $familyA->id,
            'name' => 'Alpha Bonus',
            'type' => 'income',
            'icon' => 'bi-cash',
            'color' => '#10b981',
            'is_active' => false,
        ]);

        $otherFamilyCat = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Beta Secret Category',
            'type' => 'expense',
            'icon' => 'bi-lock',
            'color' => '#ef4444',
            'is_active' => true,
        ]);

        // Unfiltered listing: includes system + own family, excludes other family
        $response = $this->actingAs($userA)->get('/categories');
        $response->assertStatus(200);
        $response->assertViewIs('categories.index');
        $response->assertViewHas('categories', function (Collection $categories) use ($systemCat, $ownActiveCat, $ownInactiveIncomeCat, $otherFamilyCat): bool {
            return $categories->contains('id', $systemCat->id)
                && $categories->contains('id', $ownActiveCat->id)
                && $categories->contains('id', $ownInactiveIncomeCat->id)
                && !$categories->contains('id', $otherFamilyCat->id);
        });

        // Filter by type=income
        $typeFiltered = $this->actingAs($userA)->get('/categories?type=income');
        $typeFiltered->assertStatus(200);
        $typeFiltered->assertViewHas('categories', function (Collection $categories) use ($ownInactiveIncomeCat, $ownActiveCat): bool {
            return $categories->contains('id', $ownInactiveIncomeCat->id)
                && !$categories->contains('id', $ownActiveCat->id);
        });

        // Filter by status=inactive
        $statusFiltered = $this->actingAs($userA)->get('/categories?status=inactive');
        $statusFiltered->assertStatus(200);
        $statusFiltered->assertViewHas('categories', function (Collection $categories) use ($ownInactiveIncomeCat, $ownActiveCat): bool {
            return $categories->contains('id', $ownInactiveIncomeCat->id)
                && !$categories->contains('id', $ownActiveCat->id);
        });

        // Filter by search
        $searchFiltered = $this->actingAs($userA)->get('/categories?search=Groceries');
        $searchFiltered->assertStatus(200);
        $searchFiltered->assertViewHas('categories', function (Collection $categories) use ($ownActiveCat, $ownInactiveIncomeCat): bool {
            return $categories->contains('id', $ownActiveCat->id)
                && !$categories->contains('id', $ownInactiveIncomeCat->id);
        });
    }

    public function test_user_can_create_custom_category(): void
    {
        [$family, $user] = $this->createFamilyWithUser('Create Family', 'CATCRE01', 'creator');

        $response = $this->actingAs($user)
            ->post('/categories', [
                'name' => 'Pet Care',
                'type' => 'expense',
                'icon' => 'bi-heart',
                'color' => '#ec4899',
                'is_active' => '1',
            ]);

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('categories', [
            'family_id' => $family->id,
            'name' => 'Pet Care',
            'type' => 'expense',
            'icon' => 'bi-heart',
            'color' => '#ec4899',
            'is_active' => 1,
        ]);
    }

    public function test_duplicate_category_name_for_same_family_and_type_fails_validation(): void
    {
        [$family, $user] = $this->createFamilyWithUser('Dup Family', 'CATDUP01', 'dup');

        Category::create([
            'family_id' => $family->id,
            'name' => 'Utilities',
            'type' => 'expense',
            'is_active' => true,
        ]);

        // Case-insensitive duplicate for same family and type should fail
        $response = $this->actingAs($user)
            ->from('/categories')
            ->post('/categories', [
                'name' => 'utilities',
                'type' => 'expense',
                'icon' => 'bi-lightning',
                'color' => '#f59e0b',
            ]);

        $response->assertRedirect('/categories');
        $response->assertSessionHasErrors(['name']);

        // Same name under different type should succeed
        $differentTypeResponse = $this->actingAs($user)
            ->post('/categories', [
                'name' => 'Utilities',
                'type' => 'income',
                'icon' => 'bi-lightning',
                'color' => '#10b981',
            ]);

        $differentTypeResponse->assertRedirect(route('categories.index'));
        $this->assertDatabaseHas('categories', [
            'family_id' => $family->id,
            'name' => 'Utilities',
            'type' => 'income',
        ]);
    }

    public function test_user_can_update_own_custom_category(): void
    {
        [$family, $user] = $this->createFamilyWithUser('Update Family', 'CATUPD01', 'updater');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Old Name',
            'type' => 'expense',
            'icon' => 'bi-tag',
            'color' => '#3b82f6',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->from('/categories')
            ->put('/categories/' . $category->id, [
                'name' => 'Updated Name',
                'type' => 'income',
                'icon' => 'bi-cash-stack',
                'color' => '#10b981',
                'is_active' => '0',
            ]);

        $response->assertRedirect('/categories');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'family_id' => $family->id,
            'name' => 'Updated Name',
            'type' => 'income',
            'icon' => 'bi-cash-stack',
            'color' => '#10b981',
            'is_active' => 0,
        ]);
    }

    public function test_cannot_change_type_when_custom_category_has_transactions(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Locked Type Family', 'CATLCK01', 'locked');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Coffee Shop',
            'type' => 'expense',
            'icon' => 'bi-cup-hot',
            'color' => '#ef4444',
            'is_active' => true,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 35000,
            'description' => 'Morning latte',
            'transaction_date' => '2026-04-01',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($user)
            ->from('/categories')
            ->put('/categories/' . $category->id, [
                'name' => 'Coffee Shop Renamed',
                'type' => 'income',
                'icon' => 'bi-cup-hot',
                'color' => '#ef4444',
            ]);

        $response->assertRedirect('/categories');
        $response->assertSessionHasErrors(['type']);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'type' => 'expense',
        ]);
    }

    public function test_user_can_toggle_custom_category_active_status(): void
    {
        [$family, $user] = $this->createFamilyWithUser('Toggle Family', 'CATTGL01', 'toggler');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Subscriptions',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $deactivate = $this->actingAs($user)
            ->from('/categories')
            ->patch('/categories/' . $category->id . '/toggle');

        $deactivate->assertRedirect('/categories');
        $deactivate->assertSessionHas('success');
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'is_active' => 0,
        ]);

        $activate = $this->actingAs($user)
            ->from('/categories')
            ->patch('/categories/' . $category->id . '/toggle');

        $activate->assertRedirect('/categories');
        $activate->assertSessionHas('success');
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'is_active' => 1,
        ]);
    }

    public function test_user_can_delete_unused_custom_category(): void
    {
        [$family, $user] = $this->createFamilyWithUser('Delete Family', 'CATDEL01', 'deleter');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Temporary Tag',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->from('/categories')
            ->delete('/categories/' . $category->id);

        $response->assertRedirect('/categories');
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_cannot_delete_custom_category_with_existing_transactions(): void
    {
        [$family, $user, $account] = $this->createFamilyWithUser('Guard Delete Family', 'CATGRD01', 'guard');

        $category = Category::create([
            'family_id' => $family->id,
            'name' => 'Rent',
            'type' => 'expense',
            'is_active' => true,
        ]);

        Transaction::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 1500000,
            'description' => 'Monthly Rent',
            'transaction_date' => '2026-04-01',
            'is_deleted' => false,
        ]);

        $response = $this->actingAs($user)
            ->from('/categories')
            ->delete('/categories/' . $category->id);

        $response->assertRedirect('/categories');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_system_category_cannot_be_updated_toggled_or_deleted(): void
    {
        [$family, $user] = $this->createFamilyWithUser('System Guard Family', 'CATSYS01', 'sysguard');

        $systemCategory = Category::create([
            'family_id' => null,
            'name' => 'System Protected',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $updateResponse = $this->actingAs($user)
            ->put('/categories/' . $systemCategory->id, [
                'name' => 'Attempted Hack',
                'type' => 'expense',
            ]);
        $updateResponse->assertStatus(403);

        $toggleResponse = $this->actingAs($user)
            ->patch('/categories/' . $systemCategory->id . '/toggle');
        $toggleResponse->assertStatus(403);

        $deleteResponse = $this->actingAs($user)
            ->delete('/categories/' . $systemCategory->id);
        $deleteResponse->assertStatus(403);

        $this->assertDatabaseHas('categories', [
            'id' => $systemCategory->id,
            'name' => 'System Protected',
            'is_active' => 1,
        ]);
    }

    public function test_cross_family_category_cannot_be_updated_toggled_or_deleted(): void
    {
        [$familyA, $userA] = $this->createFamilyWithUser('Family One', 'CATONE01', 'one');
        [$familyB, $userB] = $this->createFamilyWithUser('Family Two', 'CATTWO02', 'two');

        $familyBCategory = Category::create([
            'family_id' => $familyB->id,
            'name' => 'Family Two Exclusive',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $updateResponse = $this->actingAs($userA)
            ->put('/categories/' . $familyBCategory->id, [
                'name' => 'Hijacked',
                'type' => 'expense',
            ]);
        $updateResponse->assertStatus(403);

        $toggleResponse = $this->actingAs($userA)
            ->patch('/categories/' . $familyBCategory->id . '/toggle');
        $toggleResponse->assertStatus(403);

        $deleteResponse = $this->actingAs($userA)
            ->delete('/categories/' . $familyBCategory->id);
        $deleteResponse->assertStatus(403);

        $this->assertDatabaseHas('categories', [
            'id' => $familyBCategory->id,
            'name' => 'Family Two Exclusive',
            'is_active' => 1,
        ]);
    }
}
