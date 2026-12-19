<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Collection;

/**
 * Messages liés d'un ticket que l'utilisateur lit (Q56 §8) : ceux des
 * conversations de son périmètre, jamais une note interne, du plus ancien au
 * plus récent. L'élargissement à qui ne voit pas la conversation vient avec la
 * story 4.7 (Q53 §5).
 */
class LinkedMessages
{
    /**
     * @return Collection<int, Message>
     */
    public function handle(User $user, Perimeter $perimeter, Ticket $ticket): Collection
    {
        if ($ticket->conversation_id === null) {
            return new Collection;
        }

        return $ticket->messages()
            ->visibleTo($user, $perimeter)
            ->withoutNotes()
            ->with(['sender', 'senderUser:id,name', 'replyTo.sender', 'replyTo.senderUser:id,name', 'attachments'])
            ->orderByRaw('COALESCE(messages.telegram_date, messages.created_at) ASC, messages.id ASC')
            ->get();
    }
}
