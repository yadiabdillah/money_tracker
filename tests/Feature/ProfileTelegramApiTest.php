<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTelegramApiTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Create an isolated family and user for profile Telegram & API token tests.
     *
     * @return array{0: Family, 1: User}
     */
    private function createFamilyWithUser(array $userOverrides = []): array
    {
        $family = Family::create([
            'name' => 'Profile Integration Family',
            'invite_code' => Family::generateInviteCode(),
        ]);

        $user = User::create(array_merge([
            'family_id' => $family->id,
            'name' => 'Integration User',
            'email' => 'profile_tg_' . uniqid('', true) . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'is_active' => true,
        ], $userOverrides));

        return [$family, $user];
    }

    public function test_guest_is_redirected_to_login_from_telegram_and_api_token_routes(): void
    {
        $this->post('/profile/telegram/link-code')->assertRedirect('/login');
        $this->delete('/profile/telegram/unlink')->assertRedirect('/login');
        $this->post('/profile/api-tokens', ['name' => 'Guest Token'])->assertRedirect('/login');
        $this->delete('/profile/api-tokens/1')->assertRedirect('/login');
    }

    public function test_user_can_generate_telegram_link_code_and_see_one_time_command(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $response = $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/telegram/link-code');

        $response->assertRedirect('/profile');
        $response->assertSessionHas('telegram_link_code');
        $response->assertSessionHas('telegram_link_expires_at');

        $plainCode = (string) session('telegram_link_code');
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $plainCode);

        $user->refresh();
        $this->assertSame(hash('sha256', strtoupper($plainCode)), $user->telegram_link_token);
        $this->assertNotNull($user->telegram_link_expires_at);

        $pageResponse = $this->actingAs($user)
            ->withSession([
                'telegram_link_code' => $plainCode,
                'telegram_link_expires_at' => $user->telegram_link_expires_at,
            ])
            ->get('/profile');

        $pageResponse->assertStatus(200);
        $pageResponse->assertSee('/link ' . $plainCode);
        $pageResponse->assertSee('Not Linked');
    }

    public function test_user_can_unlink_telegram_account(): void
    {
        [, $user] = $this->createFamilyWithUser([
            'telegram_id' => 1122334455,
            'telegram_username' => 'linked_user',
            'telegram_linked_at' => now(),
        ]);

        $profileResponse = $this->actingAs($user)->get('/profile');
        $profileResponse->assertStatus(200);
        $profileResponse->assertSee('Linked');
        $profileResponse->assertSee('@linked_user');
        $profileResponse->assertSee('1122334455');

        $unlinkResponse = $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile/telegram/unlink');

        $unlinkResponse->assertRedirect('/profile');
        $unlinkResponse->assertSessionHas('success');

        $user->refresh();
        $this->assertNull($user->telegram_id);
        $this->assertNull($user->telegram_username);
        $this->assertNull($user->telegram_linked_at);
    }

    public function test_user_can_create_api_token_and_view_it_once(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $response = $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/api-tokens', [
                'name' => '  Mobile Shortcut  ',
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('plain_api_token');
        $response->assertSessionHas('success');
        $response->assertSessionHasNoErrors();

        $plainToken = (string) session('plain_api_token');
        $this->assertNotEmpty($plainToken);

        $this->assertDatabaseHas('api_tokens', [
            'user_id' => $user->id,
            'name' => 'Mobile Shortcut',
            'token_hash' => hash('sha256', $plainToken),
        ]);

        $pageResponse = $this->actingAs($user)
            ->withSession(['plain_api_token' => $plainToken])
            ->get('/profile');

        $pageResponse->assertStatus(200);
        $pageResponse->assertSee($plainToken);
        $pageResponse->assertSee('Mobile Shortcut');
    }

    public function test_api_token_creation_validates_name(): void
    {
        [, $user] = $this->createFamilyWithUser();

        $emptyResponse = $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/api-tokens', [
                'name' => '   ',
            ]);

        $emptyResponse->assertRedirect('/profile');
        $emptyResponse->assertSessionHasErrors('name');

        $longResponse = $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/api-tokens', [
                'name' => str_repeat('A', 81),
            ]);

        $longResponse->assertRedirect('/profile');
        $longResponse->assertSessionHasErrors('name');

        $this->assertSame(0, ApiToken::where('user_id', $user->id)->count());
    }

    public function test_user_can_revoke_own_token_and_cannot_revoke_other_users_token(): void
    {
        [, $userA] = $this->createFamilyWithUser();
        [, $userB] = $this->createFamilyWithUser();

        $tokenA = ApiToken::create([
            'user_id' => $userA->id,
            'name' => 'User A Token',
            'token_hash' => hash('sha256', 'token-a-' . uniqid('', true)),
        ]);

        $tokenB = ApiToken::create([
            'user_id' => $userB->id,
            'name' => 'User B Token',
            'token_hash' => hash('sha256', 'token-b-' . uniqid('', true)),
        ]);

        $forbiddenResponse = $this->actingAs($userA)
            ->delete('/profile/api-tokens/' . $tokenB->id);

        $forbiddenResponse->assertStatus(403);
        $this->assertDatabaseHas('api_tokens', ['id' => $tokenB->id]);

        $destroyResponse = $this->actingAs($userA)
            ->from('/profile')
            ->delete('/profile/api-tokens/' . $tokenA->id);

        $destroyResponse->assertRedirect('/profile');
        $destroyResponse->assertSessionHas('success');
        $this->assertDatabaseMissing('api_tokens', ['id' => $tokenA->id]);
    }
}
