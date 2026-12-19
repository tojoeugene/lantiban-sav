<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Teams\Models\Team;
use Illuminate\Database\Eloquent\Collection;

/**
 * Équipes proposées au dialogue « Nouveau ticket » (Q25, Q55 §2) : toutes,
 * par nom, avec leurs membres actifs par nom. Partagé par la liste des
 * tickets et la conversation.
 */
class TicketTeamOptions
{
    /**
     * @return Collection<int, Team>
     */
    public function handle(): Collection
    {
        return Team::query()
            ->with(['activeMembers' => fn ($members) => $members->orderBy('users.name')->orderBy('users.id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
