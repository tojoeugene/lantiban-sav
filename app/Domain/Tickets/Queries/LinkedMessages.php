<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Messages liés d'un ticket que l'utilisateur lit (Q56 §8, Q60) : ceux de ses
 * conversations et, sans les voir, ceux liés à un ticket visible ; jamais une
 * note interne, du plus ancien au plus récent. Un message cité n'est chargé
 * que s'il est lisible de la même façon.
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
            ->with([
                'sender',
                'senderUser:id,name',
                'replyTo' => fn (BelongsTo $quoted) => $quoted
                    ->visibleTo($user, $perimeter)
                    ->withoutNotes()
                    ->with(['sender', 'senderUser:id,name']),
                'attachments',
            ])
            ->orderByRaw('COALESCE(messages.telegram_date, messages.created_at) ASC, messages.id ASC')
            ->get();
    }
}
