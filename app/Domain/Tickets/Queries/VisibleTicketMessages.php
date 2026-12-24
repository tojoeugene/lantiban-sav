<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Contracts\LinkedMessageAccess;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Messages liés à un ticket que l'utilisateur lit (Q60) : la seule source est
 * `Ticket::visibleTo`, donc rien sans `tickets.view` (INV-1).
 */
class VisibleTicketMessages implements LinkedMessageAccess
{
    public function messageIds(User $user, Perimeter $perimeter): Builder
    {
        return DB::table('ticket_messages')
            ->select('message_id')
            ->whereIn('ticket_id', Ticket::query()->visibleTo($user, $perimeter)->select('tickets.id'));
    }
}
