<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Tags\Actions\AttachTags;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\TicketMessageLinks;
use App\Domain\Tickets\TicketNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Crée un ticket, avec ou sans conversation (F09, R28, R31, Q51, Q55, Q56). Le
 * numéro, le ticket, ses messages liés, l'affectation (par le service
 * d'affectation, INV-7) et l'historique (`ticket.created` puis
 * `ticket.assigned`) se font dans une seule transaction : un échec n'enregistre
 * rien. Les tags choisis s'appliquent dans la même transaction, leurs lignes
 * après `ticket.assigned` (Q66) ; un tag supprimé entre-temps refuse toute la
 * création (Q76). Un ticket créé « Résolu » reçoit sa date de résolution, créé « Fermé »
 * sa seule date de fermeture (Q55 §3).
 */
class CreateTicket
{
    public function __construct(
        private readonly TicketNumbers $numbers,
        private readonly ActivityLogger $activity,
        private readonly AssignmentService $assignments,
        private readonly TicketMessageLinks $links,
        private readonly AttachTags $tags,
    ) {}

    /**
     * @param  array{title: string, description: string|null, status: TicketStatus, priority: TicketPriority, due_at: string|null}  $fields
     * @param  list<int>  $messageIds  messages de la conversation à lier, jamais sans conversation
     * @param  list<int>  $tagIds  tags à appliquer ; l'appelant a vérifié `tags.apply`
     */
    public function handle(
        User $requester,
        array $fields,
        Team $team,
        ?User $assignee,
        ?Customer $customer,
        ?Conversation $conversation = null,
        array $messageIds = [],
        array $tagIds = [],
    ): Ticket {
        if (($conversation === null) !== ($messageIds === [])) {
            throw new LogicException('Une conversation et ses messages vont ensemble.');
        }

        return DB::transaction(function () use ($requester, $fields, $team, $assignee, $customer, $conversation, $messageIds, $tagIds): Ticket {
            $now = CarbonImmutable::now();

            $ticket = new Ticket;
            $ticket->forceFill([
                'ticket_number' => $this->numbers->next(),
                'customer_id' => $customer?->id,
                'conversation_id' => $conversation?->id,
                'title' => $fields['title'],
                'description' => $fields['description'],
                'status' => $fields['status'],
                'priority' => $fields['priority'],
                'due_at' => $fields['due_at'],
                'created_by' => $requester->id,
                'resolved_at' => $fields['status'] === TicketStatus::Resolved ? $now : null,
                'closed_at' => $fields['status'] === TicketStatus::Closed ? $now : null,
            ])->save();

            $linked = $conversation === null ? [] : $this->links->attach($ticket, $messageIds);

            // Jamais les valeurs saisies : seulement les identifiants des messages liés (Q55 §5, Q56 §9).
            $this->activity->record(
                $requester,
                ActivityAction::TicketCreated,
                $ticket,
                $conversation === null ? [] : ['message_ids' => $linked],
            );
            $this->assignments->assignTicket($requester, $ticket, $team, $assignee);

            if ($tagIds !== []) {
                $this->tags->handle($requester, $ticket, $tagIds);
            }

            TicketCreated::dispatch($ticket->id);

            return $ticket;
        });
    }
}
