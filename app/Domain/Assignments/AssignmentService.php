<?php

namespace App\Domain\Assignments;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Seul écrivain de l'équipe et du responsable d'un ticket, et de
 * `ticket_assignments` (INV-7, R11). Au Lot 4 il ne sert qu'à la première
 * affectation, à la création ; la réaffectation, ses droits et ses
 * notifications viennent avec le Lot 5 (F11).
 */
class AssignmentService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * Affecte un ticket qui n'a encore aucune affectation ouverte. À appeler
     * dans la transaction de l'appelant : le ticket, la ligne d'affectation et
     * l'historique réussissent ou échouent ensemble.
     *
     * @throws ValidationException le responsable n'est pas un membre actif de l'équipe (R16)
     */
    public function assignTicket(User $by, Ticket $ticket, Team $team, ?User $assignee): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException("L'affectation d'un ticket s'exécute dans la transaction de l'appelant.");
        }

        if ($ticket->team_id !== null || TicketAssignment::query()->where('ticket_id', $ticket->id)->whereNull('unassigned_at')->exists()) {
            throw new LogicException("La réaffectation d'un ticket n'existe pas encore (Lot 5).");
        }

        if ($assignee !== null && ! $team->activeMembers()->whereKey($assignee->id)->exists()) {
            throw ValidationException::withMessages([
                'assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie.",
            ]);
        }

        $ticket->forceFill(['team_id' => $team->id, 'assigned_user_id' => $assignee?->id])->save();

        TicketAssignment::query()->create([
            'ticket_id' => $ticket->id,
            'team_id' => $team->id,
            'user_id' => $assignee?->id,
            'assigned_by' => $by->id,
            'assigned_at' => now(),
        ]);

        $this->activity->record($by, ActivityAction::TicketAssigned, $ticket, [
            'team_id' => $team->id,
            'user_id' => $assignee?->id,
        ]);
    }
}
