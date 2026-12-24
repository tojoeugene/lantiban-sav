<?php

namespace App\Domain\Assignments\Queries;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use Illuminate\Database\Eloquent\Collection;

/**
 * Équipes du dialogue « Affecter la conversation » (F11, Q61) : celles que
 * l'utilisateur peut choisir, par nom, avec leurs membres actifs qui peuvent
 * répondre, par nom.
 */
class AssignableConversationTeams
{
    public function __construct(private readonly AssignmentRights $rights) {}

    /**
     * @return Collection<int, Team>
     */
    public function handle(User $user): Collection
    {
        $perimeter = Perimeter::for($user);

        $teams = Team::query()
            ->with(['activeMembers' => fn ($members) => $members->with('role')->orderBy('users.name')->orderBy('users.id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Team $team): bool => $this->rights->canReassign($user, $team->id, $perimeter))
            ->values();

        foreach ($teams as $team) {
            $team->setRelation('activeMembers', $team->activeMembers
                ->filter(fn (User $member): bool => $member->hasPermission(Permission::MessagesReply))
                ->values());
        }

        return $teams;
    }
}
