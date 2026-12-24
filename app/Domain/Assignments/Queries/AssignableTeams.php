<?php

namespace App\Domain\Assignments\Queries;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use Illuminate\Database\Eloquent\Collection;

/**
 * Équipes vers lesquelles l'utilisateur peut affecter (Q61 §1-2), par nom, avec
 * tous leurs membres actifs par nom : le responsable d'un ticket est n'importe
 * lequel d'entre eux (Q71 §3).
 */
class AssignableTeams
{
    public function __construct(private readonly AssignmentRights $rights) {}

    /**
     * @return Collection<int, Team>
     */
    public function handle(User $user): Collection
    {
        $perimeter = Perimeter::for($user);

        return Team::query()
            ->with(['activeMembers' => fn ($members) => $members->with('role')->orderBy('users.name')->orderBy('users.id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Team $team): bool => $this->rights->canReassign($user, $team->id, $perimeter))
            ->values();
    }
}
