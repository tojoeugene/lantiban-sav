<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Collection;

/**
 * Tickets d'une conversation que l'utilisateur voit (Q51 §9, Q56 §7) : leur
 * nombre, puis les 50 plus récents. Source du panneau de contexte et du
 * dialogue « Ajouter à un ticket existant ».
 */
class ConversationTickets
{
    public const LIMIT = 50;

    /**
     * @return array{total: int, tickets: Collection<int, Ticket>}
     */
    public function handle(User $user, Perimeter $perimeter, Conversation $conversation): array
    {
        $visible = fn () => Ticket::query()
            ->visibleTo($user, $perimeter)
            ->where('tickets.conversation_id', $conversation->id);

        return [
            'total' => $visible()->count(),
            'tickets' => $visible()
                ->orderByDesc('tickets.created_at')
                ->orderByDesc('tickets.id')
                ->limit(self::LIMIT)
                ->get(['tickets.id', 'tickets.ticket_number', 'tickets.title', 'tickets.status']),
        ];
    }
}
