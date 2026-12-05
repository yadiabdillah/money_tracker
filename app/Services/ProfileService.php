<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class ProfileService
{
    public function __construct(
        protected ApiTokenService $apiTokenService
    ) {}

    /**
     * Load profile details, Telegram link state, API tokens, and family context for the user.
     *
     * @return array{
     *     user: User,
     *     family: \App\Models\Family|null,
     *     telegram_linked: bool,
     *     telegram_username: string|null,
     *     telegram_linked_at: \Illuminate\Support\Carbon|null,
     *     api_tokens: \Illuminate\Database\Eloquent\Collection<int, \App\Models\ApiToken>
     * }
     */
    public function getProfileData(User $user): array
    {
        $user->loadMissing('family');

        return [
            'user' => $user,
            'family' => $user->family,
            'telegram_linked' => $user->telegram_id !== null,
            'telegram_username' => $user->telegram_username,
            'telegram_linked_at' => $user->telegram_linked_at,
            'api_tokens' => $this->apiTokenService->listUserTokens($user),
        ];
    }

    /**
     * Update the authenticated user's name and normalized email address.
     *
     * @param array<string, mixed> $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->update([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
        ]);

        Log::info('User profile updated', ['user_id' => $user->id]);

        return $user->fresh(['family']);
    }

    /**
     * Update the authenticated user's password (auto-hashed by User model cast).
     */
    public function updatePassword(User $user, string $newPassword): void
    {
        $user->update([
            'password' => $newPassword,
        ]);

        Log::info('User password updated', ['user_id' => $user->id]);
    }
}
