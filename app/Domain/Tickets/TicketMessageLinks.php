<?php

namespace App\Domain\Tickets;

use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Seul écrivain de `ticket_messages` (F09, R31, Q51, Q56). Revérifie la règle
 * R31 dans la transaction de l'appelant, même si la requête l'a déjà fait :
 * le ticket a une conversation et chaque message en est un message entrant ou
 * une réponse (jamais une note interne, INV-2). Un lien ne se retire pas (Q51 §8).
 */
class TicketMessageLinks
{
    /**
     * Lie les messages au ticket ; ceux qui le sont déjà sont ignorés.
     *
     * @param  list<int|string>  $messageIds
     * @return list<int> identifiants réellement ajoutés, croissants
     *
     * @throws ValidationException un message n'est pas de la conversation du ticket, ou est une note
     */
    public function attach(Ticket $ticket, array $messageIds): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException("Le lien des messages d'un ticket s'exécute dans la transaction de l'appelant.");
        }

        $ids = array_values(array_unique(array_map('intval', $messageIds)));
        sort($ids);

        $valid = $ticket->conversation_id !== null
            && $ids !== []
            && Message::query()
                ->whereKey($ids)
                ->where('messages.conversation_id', $ticket->conversation_id)
                ->withoutNotes()
                ->count() === count($ids);

        if (! $valid) {
            throw ValidationException::withMessages([
                'message_ids' => 'Ces messages ne peuvent pas être liés à un ticket.',
            ]);
        }

        $bindings = [];
        foreach ($ids as $id) {
            array_push($bindings, $ticket->id, $id);
        }

        // Deux ajouts simultanés d'un même message ne le lient qu'une fois :
        // seules les lignes réellement insérées reviennent (Q56 §5).
        $rows = DB::select(
            'insert into ticket_messages (ticket_id, message_id) values '
            .implode(',', array_fill(0, count($ids), '(?, ?)'))
            .' on conflict (ticket_id, message_id) do nothing returning message_id',
            $bindings,
        );

        $added = array_map(fn (object $row): int => (int) data_get($row, 'message_id'), $rows);
        sort($added);

        return $added;
    }
}
