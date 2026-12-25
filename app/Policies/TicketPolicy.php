<?php

namespace App\Policies;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Models\Ticket;

/**
 * Droits sur un ticket (R17) : une permission ET le périmètre du ticket
 * (`Ticket::visibleTo`), jamais un nom de rôle (INV-1).
 */
class TicketPolicy
{
    public function __construct(private readonly AssignmentRights $rights) {}

    /**
     * Lire un ticket (R17) : sert aux signaux temps réel du canal personnel.
     */
    public function view(User $user, Ticket $ticket): bool
    {
        return $this->allows($user, Permission::TicketsView, $ticket);
    }

    /**
     * Modifier titre, description, priorité, échéance et client (F09, Q57 §1).
     */
    public function update(User $user, Ticket $ticket): bool
    {
        return $this->allows($user, Permission::TicketsUpdate, $ticket);
    }

    /**
     * Changer le statut (F10, Q57 §2).
     */
    public function changeStatus(User $user, Ticket $ticket): bool
    {
        return $this->allows($user, Permission::TicketsChangeStatus, $ticket);
    }

    /**
     * Commenter un ticket (F09, R32, Q58), quel que soit son statut.
     */
    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->allows($user, Permission::TicketsComment, $ticket);
    }

    /**
     * Affecter ou réaffecter (F11, Q70 §1, Q71 §1) : ticket visible et droit
     * sur son équipe actuelle.
     */
    public function assign(User $user, Ticket $ticket): bool
    {
        return $this->visible($user, $ticket) && $this->rights->canReassign($user, $ticket->team_id);
    }

    /**
     * « M'affecter » (Q71 §4) : membre de l'équipe actuelle. Le responsable en
     * place est ignoré : le second preneur reçoit le message, pas un 403.
     */
    public function selfAssign(User $user, Ticket $ticket): bool
    {
        return $this->visible($user, $ticket) && $this->rights->canSelfAssignTicket($user, $ticket->team_id);
    }

    private function allows(User $user, Permission $permission, Ticket $ticket): bool
    {
        return $user->hasPermission($permission) && $this->visible($user, $ticket);
    }

    private function visible(User $user, Ticket $ticket): bool
    {
        return Ticket::query()->visibleTo($user)->whereKey($ticket->getKey())->exists();
    }
}
