<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Models\Ticket;

/**
 * Droits sur un ticket (R17) : une permission ET le périmètre du ticket
 * (`Ticket::visibleTo`), jamais un nom de rôle (INV-1).
 */
class TicketPolicy
{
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

    private function allows(User $user, Permission $permission, Ticket $ticket): bool
    {
        return $user->hasPermission($permission)
            && Ticket::query()->visibleTo($user)->whereKey($ticket->getKey())->exists();
    }
}
