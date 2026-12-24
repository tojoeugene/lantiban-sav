<?php

namespace App\Domain\Assignments;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;

/**
 * Droit d'affecter et de réaffecter, par équipe (R17, Q61 §1-2) : partout avec
 * la permission globale, sinon dans ses seules équipes avec la permission
 * d'équipe. Jamais un nom de rôle (INV-1).
 */
final class AssignmentRights
{
    /**
     * Sans équipe (`null`), seul le droit global suffit.
     */
    public function canReassign(User $user, ?int $teamId, ?Perimeter $perimeter = null): bool
    {
        if ($user->hasPermission(Permission::AssignmentsReassignAll)) {
            return true;
        }

        if ($teamId === null || ! $user->hasPermission(Permission::AssignmentsReassignTeam)) {
            return false;
        }

        return in_array($teamId, ($perimeter ?? Perimeter::for($user))->teamIds(), true);
    }

    public function canReassignSomewhere(User $user): bool
    {
        return $user->hasPermission(Permission::AssignmentsReassignAll)
            || $user->hasPermission(Permission::AssignmentsReassignTeam);
    }
}
