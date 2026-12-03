<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateFamilyRequest;
use App\Http\Requests\UpdateMemberRoleRequest;
use App\Models\User;
use App\Services\FamilyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FamilyController extends Controller
{
    public function __construct(
        protected FamilyService $familyService
    ) {}

    /**
     * Display family workspace details, invite code, and member directory.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $data = $this->familyService->getFamilyWorkspaceData($user);

        return view('family.index', [
            'user' => $user,
            'family' => $data['family'],
            'members' => $data['members'],
            'summary' => $data['summary'],
        ]);
    }

    /**
     * Update the family name (admin only).
     */
    public function update(UpdateFamilyRequest $request): RedirectResponse
    {
        $this->familyService->updateFamilyName($request->user(), $request->validated('name'));

        return redirect()
            ->route('family.index')
            ->with('success', 'Family name updated successfully.');
    }

    /**
     * Regenerate the family invite code (admin only).
     */
    public function regenerateInvite(Request $request): RedirectResponse
    {
        $this->familyService->regenerateInviteCode($request->user());

        return redirect()
            ->route('family.index')
            ->with('success', 'Invite code regenerated successfully.');
    }

    /**
     * Update a family member's role (admin only).
     */
    public function updateMemberRole(UpdateMemberRoleRequest $request, User $user): RedirectResponse
    {
        $result = $this->familyService->updateMemberRole(
            $request->user(),
            $user,
            $request->validated('role')
        );

        return redirect()
            ->route('family.index')
            ->with($result['updated'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Toggle a family member's active status (admin only).
     */
    public function toggleMember(Request $request, User $user): RedirectResponse
    {
        $result = $this->familyService->toggleMemberStatus($request->user(), $user);

        return redirect()
            ->route('family.index')
            ->with($result['toggled'] ? 'success' : 'error', $result['message']);
    }
}
