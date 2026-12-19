<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Events\TicketMessagesAdded;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\TicketMessageLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute des messages d'une conversation à un ticket de cette conversation
 * (F09, R31, Q51 §7, Q56 §5, §9). Ne change ni le statut, ni l'échéance, ni
 * l'affectation du ticket : il n'est jamais enregistré. Les liens et la ligne
 * d'historique réussissent ou échouent ensemble.
 */
class AddMessagesToTicket
{
    public function __construct(
        private readonly TicketMessageLinks $links,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  list<int>  $messageIds
     * @return list<int> identifiants réellement ajoutés, croissants
     *
     * @throws ValidationException ticket d'une autre conversation, ou tous les messages déjà liés
     */
    public function handle(User $by, Conversation $conversation, Ticket $ticket, array $messageIds): array
    {
        return DB::transaction(function () use ($by, $conversation, $ticket, $messageIds): array {
            if ($ticket->conversation_id !== $conversation->id) {
                throw ValidationException::withMessages([
                    'message_ids' => 'Ces messages ne peuvent pas être liés à un ticket.',
                ]);
            }

            $added = $this->links->attach($ticket, $messageIds);

            if ($added === []) {
                throw ValidationException::withMessages([
                    'message_ids' => 'Ces messages sont déjà liés à ce ticket.',
                ]);
            }

            $this->activity->record($by, ActivityAction::TicketMessagesAdded, $ticket, ['message_ids' => $added]);

            TicketMessagesAdded::dispatch($ticket->id, $added);

            return $added;
        });
    }
}
