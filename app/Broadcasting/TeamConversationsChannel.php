<?php

namespace App\Broadcasting;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;

/**
 * Canal `team.{id}.conversations` : les lignes de la liste d'une équipe. Accès
 * global avec `conversations.view_all`, sinon `conversations.view` ET équipe de
 * l'utilisateur (R17, INV-1). Un identifiant non numérique ou inconnu donne 403.
 */
class TeamConversationsChannel
{
    public function join(User $user, string $team): bool
    {
        if (! $user->is_active || ! ctype_digit($team)) {
            return false;
        }

        $teamId = Team::query()->whereKey((int) $team)->value('id');

        if ($teamId === null) {
            return false;
        }

        $perimeter = Perimeter::for($user);

        return $perimeter->globalFor(Permission::ConversationsViewAll)
            || ($user->hasPermission(Permission::ConversationsView) && in_array((int) $teamId, $perimeter->teamIds(), true));
    }
}
