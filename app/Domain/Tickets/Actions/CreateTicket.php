<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\TicketNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Crée un ticket sans conversation (F09, R28, Q51, Q55). Le numéro, le ticket,
 * l'affectation (par le service d'affectation, INV-7) et l'historique
 * (`ticket.created` puis `ticket.assigned`) se font dans une seule
 * transaction : un échec n'enregistre rien. Un ticket créé « Résolu » reçoit
 * sa date de résolution, créé « Fermé » sa seule date de fermeture (Q55 §3).
 */
class CreateTicket
{
    public function __construct(
        private readonly TicketNumbers $numbers,
        private readonly ActivityLogger $activity,
        private readonly AssignmentService $assignments,
    ) {}

    /**
     * @param  array{title: string, description: string|null, status: TicketStatus, priority: TicketPriority, due_at: string|null}  $fields
     */
    public function handle(User $requester, array $fields, Team $team, ?User $assignee, ?Customer $customer): Ticket
    {
        return DB::transaction(function () use ($requester, $fields, $team, $assignee, $customer): Ticket {
            $now = CarbonImmutable::now();

            $ticket = new Ticket;
            $ticket->forceFill([
                'ticket_number' => $this->numbers->next(),
                'customer_id' => $customer?->id,
                'title' => $fields['title'],
                'description' => $fields['description'],
                'status' => $fields['status'],
                'priority' => $fields['priority'],
                'due_at' => $fields['due_at'],
                'created_by' => $requester->id,
                'resolved_at' => $fields['status'] === TicketStatus::Resolved ? $now : null,
                'closed_at' => $fields['status'] === TicketStatus::Closed ? $now : null,
            ])->save();

            // Aucun détail : jamais les valeurs saisies (Q55 §5).
            $this->activity->record($requester, ActivityAction::TicketCreated, $ticket);
            $this->assignments->assignTicket($requester, $ticket, $team, $assignee);

            TicketCreated::dispatch($ticket->id);

            return $ticket;
        });
    }
}
