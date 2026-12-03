<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family with an admin user and optional member user.
     *
     * @return array{0: Family, 1: User, 2: User}
     */
    private function createFamilyWithAdminAndMember(
        string $familyName = 'Alpha Family',
        string $inviteCode = 'FAMTEST1',
        string $prefix = 'alpha'
    ): array {
        $family = Family::create([
            'name' => $familyName,
            'invite_code' => $inviteCode,
        ]);

        $admin = User::create([
            'family_id' => $family->id,
            'name' => $familyName . ' Admin',
            'email' => $prefix . '_admin_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $member = User::create([
            'family_id' => $family->id,
            'name' => $familyName . ' Member',
            'email' => $prefix . '_member_' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'is_active' => true,
        ]);

        return [$family, $admin, $member];
    }

    public function test_guest_is_redirected_to_login_from_family(): void
    {
        $response = $this->get('/family');

        $response->assertRedirect('/login');
    }

    public function test_regular_member_can_view_family_without_admin_controls(): void
    {
        [$family, $admin, $member] = $this->createFamilyWithAdminAndMember('Smith Household', 'SMITH001', 'smith');

        $response = $this->actingAs($member)->get('/family');

        $response->assertStatus(200);
        $response->assertSee($family->name);
        $response->assertSee($family->invite_code);
        $response->assertSee($admin->name);
        $response->assertSee($member->name);

        $response->assertDontSee('edit-family-btn');
        $response->assertDontSee('regenerate-invite-btn');
        $response->assertDontSee('editFamilyModal');
        $response->assertDontSee('regenerateInviteModal');
        $response->assertDontSee('role-toggle-form');
        $response->assertDontSee('member-toggle-form');
    }

    public function test_regular_member_receives_403_on_all_admin_family_mutations(): void
    {
        [, $admin, $member] = $this->createFamilyWithAdminAndMember('Blocked Household', 'BLOCK001', 'block');

        $this->actingAs($member)
            ->put('/family', ['name' => 'Unauthorized Rename'])
            ->assertStatus(403);

        $this->actingAs($member)
            ->post('/family/regenerate-invite')
            ->assertStatus(403);

        $this->actingAs($member)
            ->patch("/family/members/{$admin->id}/role", ['role' => 'member'])
            ->assertStatus(403);

        $this->actingAs($member)
            ->patch("/family/members/{$admin->id}/toggle")
            ->assertStatus(403);
    }

    public function test_admin_can_update_family_name(): void
    {
        [$family, $admin] = $this->createFamilyWithAdminAndMember('Old Family Name', 'RENAM001', 'rename');

        $response = $this->actingAs($admin)
            ->from('/family')
            ->put('/family', ['name' => '  Updated Household Name  ']);

        $response->assertRedirect('/family');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('families', [
            'id' => $family->id,
            'name' => 'Updated Household Name',
        ]);
    }

    public function test_admin_update_family_name_fails_validation_for_empty_or_too_long_name(): void
    {
        [$family, $admin] = $this->createFamilyWithAdminAndMember('Valid Family Name', 'VALID001', 'valid');

        $emptyResponse = $this->actingAs($admin)
            ->from('/family')
            ->put('/family', ['name' => '   ']);

        $emptyResponse->assertRedirect('/family');
        $emptyResponse->assertSessionHasErrors('name');

        $tooLongResponse = $this->actingAs($admin)
            ->from('/family')
            ->put('/family', ['name' => str_repeat('A', 101)]);

        $tooLongResponse->assertRedirect('/family');
        $tooLongResponse->assertSessionHasErrors('name');

        $this->assertDatabaseHas('families', [
            'id' => $family->id,
            'name' => 'Valid Family Name',
        ]);
    }

    public function test_admin_can_regenerate_invite_code(): void
    {
        [$family, $admin] = $this->createFamilyWithAdminAndMember('Invite Family', 'OLDINV01', 'invite');

        $response = $this->actingAs($admin)
            ->from('/family')
            ->post('/family/regenerate-invite');

        $response->assertRedirect('/family');
        $response->assertSessionHas('success');

        $family->refresh();
        $this->assertNotSame('OLDINV01', $family->invite_code);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $family->invite_code);
    }

    public function test_admin_can_promote_member_and_demote_another_admin(): void
    {
        [$family, $admin, $member] = $this->createFamilyWithAdminAndMember('Role Family', 'ROLE0001', 'role');

        $promoteResponse = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$member->id}/role", ['role' => 'admin']);

        $promoteResponse->assertRedirect('/family');
        $promoteResponse->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'family_id' => $family->id,
            'role' => 'admin',
        ]);

        $demoteResponse = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$member->id}/role", ['role' => 'member']);

        $demoteResponse->assertRedirect('/family');
        $demoteResponse->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'family_id' => $family->id,
            'role' => 'member',
        ]);
    }

    public function test_admin_cannot_demote_self(): void
    {
        [, $admin] = $this->createFamilyWithAdminAndMember('Self Role Family', 'SELF0001', 'selfrole');

        $response = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$admin->id}/role", ['role' => 'member']);

        $response->assertRedirect('/family');
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => 'admin',
        ]);
    }

    public function test_admin_can_deactivate_and_reactivate_another_member(): void
    {
        [, $admin, $member] = $this->createFamilyWithAdminAndMember('Toggle Family', 'TOGGL001', 'toggle');

        $deactivateResponse = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$member->id}/toggle");

        $deactivateResponse->assertRedirect('/family');
        $deactivateResponse->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'is_active' => 0,
        ]);

        $reactivateResponse = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$member->id}/toggle");

        $reactivateResponse->assertRedirect('/family');
        $reactivateResponse->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'is_active' => 1,
        ]);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        [, $admin] = $this->createFamilyWithAdminAndMember('Self Toggle Family', 'SELFT001', 'selftoggle');

        $response = $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$admin->id}/toggle");

        $response->assertRedirect('/family');
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'is_active' => 1,
        ]);
    }

    public function test_deactivated_member_cannot_log_in(): void
    {
        [, $admin, $member] = $this->createFamilyWithAdminAndMember('Login Block Family', 'LOGBL001', 'logblock');

        $this->actingAs($admin)
            ->from('/family')
            ->patch("/family/members/{$member->id}/toggle")
            ->assertRedirect('/family');

        $this->post('/logout');

        $loginResponse = $this->post('/login', [
            'email' => $member->email,
            'password' => 'password123',
        ]);

        $this->assertGuest();
        $loginResponse->assertSessionHasErrors('email');
    }

    public function test_admin_cannot_modify_members_from_another_family(): void
    {
        [, $adminA] = $this->createFamilyWithAdminAndMember('Family A', 'FAMA0001', 'fama');
        [, , $memberB] = $this->createFamilyWithAdminAndMember('Family B', 'FAMB0002', 'famb');

        $this->actingAs($adminA)
            ->patch("/family/members/{$memberB->id}/role", ['role' => 'admin'])
            ->assertStatus(403);

        $this->actingAs($adminA)
            ->patch("/family/members/{$memberB->id}/toggle")
            ->assertStatus(403);

        $this->assertDatabaseHas('users', [
            'id' => $memberB->id,
            'role' => 'member',
            'is_active' => 1,
        ]);
    }
}
