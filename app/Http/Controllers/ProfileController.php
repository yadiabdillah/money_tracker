<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        protected ProfileService $profileService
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
}
