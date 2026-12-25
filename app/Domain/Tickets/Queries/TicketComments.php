<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketComment;
use Illuminate\Database\Eloquent\Collection;

/**
 * Commentaires d'un ticket (Q58 §1) : tous, du plus ancien au plus récent
 * (ordre d'enregistrement), sans pagination en V1. L'appelant a déjà résolu
 * un ticket visible (INV-1).
 */
class TicketComments
{
    /**
     * @return Collection<int, TicketComment>
     */
    public function handle(Ticket $ticket): Collection
    {
        return TicketComment::query()
            ->where('ticket_id', $ticket->id)
            ->with(['author:id,name', 'mentions'])
            ->orderBy('id')
            ->get();
    }
}
