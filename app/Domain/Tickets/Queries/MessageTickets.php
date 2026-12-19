<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Models\Ticket;

/**
 * Pastilles des messages du fil (Q51 §9, Q56 §6) : pour chaque message, les
 * tickets que l'utilisateur voit et auxquels il est lié, triés par la partie
 * numérique du numéro (un préfixe changé ne casse pas l'ordre). Un ticket
 * hors du périmètre n'apparaît jamais.
 */
class MessageTickets
{
    /**
     * @param  list<int>  $messageIds
     * @return array<int, list<Ticket>> tickets (`id`, `ticket_number`, `status`) par identifiant de message
     */
    public function handle(User $user, Perimeter $perimeter, array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        $rows = Ticket::query()
            ->visibleTo($user, $perimeter)
            ->join('ticket_messages', 'ticket_messages.ticket_id', '=', 'tickets.id')
            ->whereIn('ticket_messages.message_id', $messageIds)
            ->orderByRaw("CAST(substring(tickets.ticket_number from '([0-9]+)$') AS bigint)")
            ->orderBy('tickets.id')
            ->get(['tickets.id', 'tickets.ticket_number', 'tickets.status', 'ticket_messages.message_id as linked_message_id']);

        $byMessage = [];

        foreach ($rows as $ticket) {
            $byMessage[(int) $ticket->getAttribute('linked_message_id')][] = $ticket;
        }

        return $byMessage;
    }
}
