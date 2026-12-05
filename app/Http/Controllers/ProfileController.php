<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiTokenRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\ApiToken;
use App\Services\ApiTokenService;
use App\Services\ProfileService;
use App\Services\TelegramBotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        protected ProfileService $profileService,
        protected TelegramBotService $telegramBotService,
        protected ApiTokenService $apiTokenService
    ) {}

    /**
     * Display the authenticated user's profile and password settings page.
     */
    public function edit(Request $request): View
    {
        $data = $this->profileService->getProfileData($request->user());

        return view('profile.edit', $data);
    }

    /**
     * Update the authenticated user's profile information.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->profileService->updateProfile($request->user(), $request->validated());

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Profile updated successfully.');
    }

    /**
     * Update the authenticated user's password while preserving the active session.
     */
    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $this->profileService->updatePassword($request->user(), $request->validated('password'));
        $request->session()->regenerateToken();

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Password updated successfully.');
    }

    /**
     * Generate a one-time Telegram link code for the authenticated user.
     */
    public function generateTelegramLinkCode(Request $request): RedirectResponse
    {
        $linkData = $this->telegramBotService->generateLinkCode($request->user());

        return redirect()
            ->route('profile.edit')
            ->with('telegram_link_code', $linkData['code'])
            ->with('telegram_link_expires_at', $linkData['expires_at'])
            ->with('success', 'Telegram link code generated. Send /link ' . $linkData['code'] . ' to the bot within 15 minutes.');
    }

    /**
     * Unlink the authenticated user's Telegram account.
     */
    public function unlinkTelegram(Request $request): RedirectResponse
    {
        $this->telegramBotService->unlinkUser($request->user());

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Telegram account unlinked successfully.');
    }

    /**
     * Create a new REST API Bearer token for the authenticated user.
     */
    public function storeApiToken(StoreApiTokenRequest $request): RedirectResponse
    {
        $result = $this->apiTokenService->createToken($request->user(), $request->validated('name'));

        $plainToken = is_array($result)
            ? ($result['plain_text_token']
                ?? $result['plain_token']
                ?? $result['plain_api_token']
                ?? $result['plainTextToken']
                ?? $result['plain_text']
                ?? (is_string($result['token'] ?? null) ? $result['token'] : ''))
            : (is_string($result) ? $result : '');

        return redirect()
            ->route('profile.edit')
            ->with('plain_api_token', $plainToken)
            ->with('success', 'API token created. Copy it now as it will not be shown again.');
    }

    /**
     * Revoke an existing REST API token owned by the authenticated user.
     */
    public function destroyApiToken(Request $request, ApiToken $apiToken): RedirectResponse
    {
        if ((int) $apiToken->user_id !== (int) $request->user()->id) {
            abort(403, 'You are not authorized to revoke this API token.');
        }

        $this->apiTokenService->revokeToken($request->user(), $apiToken);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'API token revoked successfully.');
    }
}
