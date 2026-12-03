<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family and user for profile tests.
     *
     * @return array{0: Family, 1: User}
     */
    private function createFamilyWithUser(
        string $role = 'member',
        ?int $telegramId = null,
        string $familyName = 'Profile Household'
    ): array {
        $family = Family::create([
            'name' => $familyName,
            'invite_code' => Family::generateInviteCode(),
        ]);

        $user = User::create([
            'family_id' => $family->id,
            'name' => 'Profile User',
            'email' => 'profile_' . uniqid('', true) . '@example.com',
            'password' => Hash::make('password123'),
            'telegram_id' => $telegramId,
            'role' => $role,
            'is_active' => true,
        ]);

        return [$family, $user];
    }

    public function test_guest_is_redirected_to_login_from_profile_routes(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->put('/profile', [])->assertRedirect('/login');
        $this->put('/profile/password', [])->assertRedirect('/login');
    }

    public function test_authenticated_user_can_view_profile_page(): void
    {
        [$family, $member] = $this->createFamilyWithUser('member', null, 'Member Household');

        $response = $this->actingAs($member)->get('/profile');

        $response->assertStatus(200);
        $response->assertSee($member->name);
        $response->assertSee($member->email);
        $response->assertSee('Member');
        $response->assertSee($family->name);
        $response->assertSee('Not Linked');
        $response->assertSee($member->created_at->format('d M Y'));

        [$adminFamily, $admin] = $this->createFamilyWithUser('admin', 987654321, 'Admin Household');

        $adminResponse = $this->actingAs($admin)->get('/profile');

        $adminResponse->assertStatus(200);
        $adminResponse->assertSee($admin->name);
        $adminResponse->assertSee($admin->email);
        $adminResponse->assertSee('Admin');
        $adminResponse->assertSee($adminFamily->name);
        $adminResponse->assertSee('Linked');
    }

    public function test_user_can_update_profile_name_and_email(): void
    {
        [, $user] = $this->createFamilyWithUser();
        $suffix = str_replace('.', '', uniqid('', true));
        $expectedEmail = "jane.doe.{$suffix}@example.com";

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => '  Jane Doe  ',
                'email' => "  JANE.DOE.{$suffix}@EXAMPLE.COM  ",
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('success');
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Jane Doe',
            'email' => $expectedEmail,
        ]);
    }

    public function test_user_can_update_name_while_keeping_own_email(): void
    {
        [, $user] = $this->createFamilyWithUser();
        $originalEmail = $user->email;

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => 'Updated Own Name',
                'email' => $originalEmail,
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('success');
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Own Name',
            'email' => $originalEmail,
        ]);
    }

    public function test_profile_update_fails_when_email_is_taken_by_another_user(): void
    {
        [, $user] = $this->createFamilyWithUser();
        [, $otherUser] = $this->createFamilyWithUser();

        $originalName = $user->name;
        $originalEmail = $user->email;

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => 'Should Not Save',
                'email' => strtoupper($otherUser->email),
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHasErrors('email');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => $originalName,
            'email' => $originalEmail,
        ]);
    }

    public function test_profile_update_validates_required_and_format_rules(): void
    {
        [, $user] = $this->createFamilyWithUser();
        $originalName = $user->name;
        $originalEmail = $user->email;

        $invalidResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => '   ',
                'email' => 'invalid-email-format',
            ]);

        $invalidResponse->assertRedirect('/profile');
        $invalidResponse->assertSessionHasErrors(['name', 'email']);

        $tooLongResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => str_repeat('A', 101),
                'email' => '',
            ]);

        $tooLongResponse->assertRedirect('/profile');
        $tooLongResponse->assertSessionHasErrors(['name', 'email']);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => $originalName,
            'email' => $originalEmail,
        ]);
    }

    public function test_user_can_change_password_with_valid_current_password(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'password123',
                'password' => 'newsecret99',
                'password_confirmation' => 'newsecret99',
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('success');
        $response->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertTrue(Hash::check('newsecret99', $user->password));
        $this->assertFalse(Hash::check('password123', $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_change_fails_with_incorrect_current_password(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'wrong-password',
                'password' => 'newsecret99',
                'password_confirmation' => 'newsecret99',
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHasErrors('current_password');

        $user->refresh();
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_password_change_fails_on_short_or_mismatched_confirmation(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $shortResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'password123',
                'password' => 'short12',
                'password_confirmation' => 'short12',
            ]);

        $shortResponse->assertRedirect('/profile');
        $shortResponse->assertSessionHasErrors('password');

        $mismatchResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'password123',
                'password' => 'newsecret99',
                'password_confirmation' => 'different99',
            ]);

        $mismatchResponse->assertRedirect('/profile');
        $mismatchResponse->assertSessionHasErrors('password');

        $user->refresh();
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_profile_and_password_updates_ignore_arbitrary_user_id_or_role_in_payload(): void
    {
        [$family, $user] = $this->createFamilyWithUser('member', null, 'Primary Household');
        [$otherFamily, $otherUser] = $this->createFamilyWithUser('admin', null, 'Other Household');

        $otherOriginalName = $otherUser->name;
        $otherOriginalEmail = $otherUser->email;
        $otherOriginalPasswordHash = $otherUser->password;

        $newSelfEmail = 'self_' . str_replace('.', '', uniqid('', true)) . '@example.com';

        $profileResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'user_id' => $otherUser->id,
                'id' => $otherUser->id,
                'family_id' => $otherFamily->id,
                'role' => 'admin',
                'is_active' => false,
                'name' => 'Self Updated',
                'email' => $newSelfEmail,
            ]);

        $profileResponse->assertRedirect('/profile');
        $profileResponse->assertSessionHas('success');

        $user->refresh();
        $otherUser->refresh();

        $this->assertSame('Self Updated', $user->name);
        $this->assertSame($newSelfEmail, $user->email);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame($family->id, $user->family_id);

        $this->assertSame($otherOriginalName, $otherUser->name);
        $this->assertSame($otherOriginalEmail, $otherUser->email);
        $this->assertSame('admin', $otherUser->role);

        $passwordResponse = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'user_id' => $otherUser->id,
                'id' => $otherUser->id,
                'role' => 'admin',
                'current_password' => 'password123',
                'password' => 'updatedpass99',
                'password_confirmation' => 'updatedpass99',
            ]);

        $passwordResponse->assertRedirect('/profile');
        $passwordResponse->assertSessionHas('success');

        $user->refresh();
        $otherUser->refresh();

        $this->assertTrue(Hash::check('updatedpass99', $user->password));
        $this->assertSame('member', $user->role);
        $this->assertSame($otherOriginalPasswordHash, $otherUser->password);
    }
}
