<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class FamilyService
{
    /**
     * Load family workspace details, member list (with non-deleted transaction counts), and KPI summary.
     *
     * @return array{
     *     family: ?Family,
     *     members: Collection<int, User>,
     *     summary: array{
     *         total_members: int,
     *         active_members: int,
     *         telegram_linked_count: int,
     *         active_admins_count: int
     *     }
     * }
     */
    public function getFamilyWorkspaceData(User $actor): array
    {
        if ($actor->family_id === null) {
            return [
                'family' => null,
                'members' => new Collection(),
                'summary' => [
                    'total_members' => 0,
                    'active_members' => 0,
                    'telegram_linked_count' => 0,
                    'active_admins_count' => 0,
                ],
            ];
        }

        $family = Family::query()->find($actor->family_id);

        $members = User::query()
            ->where('family_id', $actor->family_id)
            ->withCount(['transactions as transactions_count' => function ($query) {
                $query->where('is_deleted', false);
            }])
            ->orderByDesc('is_active')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return [
            'family' => $family,
            'members' => $members,
            'summary' => [
                'total_members' => $members->count(),
                'active_members' => $members->where('is_active', true)->count(),
                'telegram_linked_count' => $members->whereNotNull('telegram_id')->count(),
                'active_admins_count' => $members->where('role', 'admin')->where('is_active', true)->count(),
            ],
        ];
    }

    /**
     * Update the actor's family name (admin only).
     */
    public function updateFamilyName(User $actor, string $name): Family
    {
        abort_unless($actor->family_id !== null && $actor->isAdmin(), 403);

        $family = Family::query()->findOrFail($actor->family_id);
        $family->name = trim($name);
        $family->save();

        return $family;
    }

    /**
     * Generate and persist a new unique 8-character invite code (admin only).
     */
    public function regenerateInviteCode(User $actor): Family
    {
        abort_unless($actor->family_id !== null && $actor->isAdmin(), 403);

        $family = Family::query()->findOrFail($actor->family_id);
        $family->invite_code = Family::generateInviteCode();
        $family->save();

        return $family;
    }

    /**
     * Update a family member's role ('admin' | 'member') with self-demotion and last-admin guards.
     *
     * @return array{updated: bool, message: string}
     */
    public function updateMemberRole(User $actor, User $targetUser, string $newRole): array
    {
        abort_unless($actor->family_id !== null && $actor->isAdmin(), 403);
        abort_unless((int) $targetUser->family_id === (int) $actor->family_id, 403);

        if ((int) $actor->id === (int) $targetUser->id && $newRole !== 'admin') {
            return [
                'updated' => false,
                'message' => 'You cannot demote yourself from admin.',
            ];
        }

        if ($targetUser->role === 'admin' && $newRole === 'member' && $targetUser->is_active) {
            if ($this->activeAdminCount((int) $actor->family_id) <= 1) {
                return [
                    'updated' => false,
                    'message' => 'At least one active admin must remain in the family.',
                ];
            }
        }

        $targetUser->role = $newRole;
        $targetUser->save();

        return [
            'updated' => true,
            'message' => "{$targetUser->name}'s role updated to " . ucfirst($newRole) . '.',
        ];
    }

    /**
     * Toggle a family member's active status with self-deactivation and last-admin guards.
     *
     * @return array{toggled: bool, message: string}
     */
    public function toggleMemberStatus(User $actor, User $targetUser): array
    {
        abort_unless($actor->family_id !== null && $actor->isAdmin(), 403);
        abort_unless((int) $targetUser->family_id === (int) $actor->family_id, 403);

        if ((int) $actor->id === (int) $targetUser->id) {
            return [
                'toggled' => false,
                'message' => 'You cannot deactivate your own account.',
            ];
        }

        if ($targetUser->is_active && $targetUser->role === 'admin') {
            if ($this->activeAdminCount((int) $actor->family_id) <= 1) {
                return [
                    'toggled' => false,
                    'message' => 'Cannot deactivate the last active family admin.',
                ];
            }
        }

        $targetUser->is_active = !$targetUser->is_active;
        $targetUser->save();

        return [
            'toggled' => true,
            'message' => $targetUser->is_active
                ? "{$targetUser->name} has been activated."
                : "{$targetUser->name} has been deactivated.",
        ];
    }

    /**
     * Count active administrators in the given family.
     */
    protected function activeAdminCount(int $familyId): int
    {
        return User::query()
            ->where('family_id', $familyId)
            ->where('role', 'admin')
            ->where('is_active', true)
            ->count();
    }
}
