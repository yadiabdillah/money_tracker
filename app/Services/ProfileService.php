<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class ProfileService
{
    /**
     * Load profile details and related family context for the authenticated user.
     *
     * @return array{user: User, family: \App\Models\Family|null, telegram_linked: bool}
     */
    public function getProfileData(User $user): array
    {
        $user->loadMissing('family');

        return [
            'user' => $user,
            'family' => $user->family,
            'telegram_linked' => $user->telegram_id !== null,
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
