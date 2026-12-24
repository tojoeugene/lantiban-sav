<?php

namespace App\Domain\Assignments;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Models\ConversationAssignment;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Seul écrivain de l'équipe et du responsable d'un ticket et d'une
 * conversation, de `ticket_assignments` et de `conversation_assignments`
 * (INV-7, R11). Pour un ticket il ne sert encore qu'à la première affectation,
 * à la création ; sa réaffectation viendra avec la suite du Lot 5.
 */
class AssignmentService
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly AssignmentRights $rights,
    ) {}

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

    /**
     * Confie une conversation à une équipe et, s'il est donné, à un agent
     * (F11, Q61). Les droits sont revérifiés sur la ligne verrouillée (Q70 §2) ;
     * une demande identique n'écrit rien, même si l'agent en place ne peut
     * plus être choisi (Q70 §3).
     *
     * @return bool vrai quand l'affectation a changé
     *
     * @throws ModelNotFoundException la conversation n'est plus dans le périmètre
     * @throws AuthorizationException l'équipe actuelle n'est pas réaffectable
     * @throws ValidationException équipe choisie ou agent refusé
     */
    public function assignConversation(User $by, Conversation $conversation, Team $team, ?int $assigneeId): bool
    {
        return DB::transaction(function () use ($by, $conversation, $team, $assigneeId): bool {
            $row = $this->lockVisible($by, $conversation);
            $perimeter = Perimeter::for($by);

            if (! $this->rights->canReassign($by, $row->team_id, $perimeter)) {
                throw new AuthorizationException;
            }

            if (! $this->rights->canReassign($by, $team->id, $perimeter)) {
                throw ValidationException::withMessages(['team_id' => 'Choisissez une de vos équipes.']);
            }

            if ($row->team_id === $team->id && $row->assigned_user_id === $assigneeId) {
                return false;
            }

            if ($assigneeId !== null) {
                $this->ensureCanHandle($team, $assigneeId);
            }

            $this->writeConversation($by, $row, $team->id, $assigneeId);

            return true;
        });
    }

    /**
     * « M'affecter » (F11, Q61 §3) : l'équipe est gardée, il faut en être
     * membre, et la conversation ne doit pas avoir de responsable.
     *
     * @return bool vrai quand l'affectation a changé
     *
     * @throws ModelNotFoundException la conversation n'est plus dans le périmètre
     * @throws AuthorizationException pas le droit, pas d'équipe ou pas membre
     * @throws ValidationException déjà affectée à un collègue
     */
    public function selfAssignConversation(User $by, Conversation $conversation): bool
    {
        return DB::transaction(function () use ($by, $conversation): bool {
            $row = $this->lockVisible($by, $conversation);
            $team = $row->team_id === null ? null : Team::query()->find($row->team_id);

            if (! $by->hasPermission(Permission::ConversationsSelfAssign)
                || $team === null
                || ! in_array($team->id, Perimeter::for($by)->teamIds(), true)) {
                throw new AuthorizationException;
            }

            if ($row->assigned_user_id === $by->id) {
                return false;
            }

            if ($row->assigned_user_id !== null) {
                $name = User::query()->whereKey($row->assigned_user_id)->value('name');

                // `finish` : un nom qui se termine par un point (« Hery R. ») n'en reçoit pas un second.
                throw ValidationException::withMessages(['assignment' => Str::finish("Cette conversation est déjà affectée à {$name}", '.')]);
            }

            $this->ensureCanHandle($team, $by->id);
            $this->writeConversation($by, $row, $team->id, $by->id);

            return true;
        });
    }

    /**
     * Verrouille la conversation dans le périmètre de l'auteur : PostgreSQL
     * réévalue la condition sur la version de la ligne qu'il verrouille.
     */
    private function lockVisible(User $by, Conversation $conversation): Conversation
    {
        return Conversation::query()->visibleTo($by)->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Agent d'une conversation : membre actif de l'équipe qui peut répondre (Q61 §4).
     *
     * @throws ValidationException
     */
    private function ensureCanHandle(Team $team, int $userId): void
    {
        $user = $team->activeMembers()->with('role')->find($userId);

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie.",
            ]);
        }

        if (! $user->hasPermission(Permission::MessagesReply)) {
            throw ValidationException::withMessages([
                'assigned_user_id' => 'Cet agent ne peut pas traiter les conversations.',
            ]);
        }
    }

    /**
     * Ligne de la conversation, lignes d'affectation et historique, dans la
     * transaction de l'appelant (AD-12) ; l'événement part après validation.
     */
    private function writeConversation(User $by, Conversation $row, int $teamId, ?int $assigneeId): void
    {
        $now = now();
        $fromTeamId = $row->team_id;
        $fromUserId = $row->assigned_user_id;

        $row->forceFill(['team_id' => $teamId, 'assigned_user_id' => $assigneeId])->save();

        ConversationAssignment::query()
            ->where('conversation_id', $row->id)
            ->whereNull('unassigned_at')
            ->update(['unassigned_at' => $now]);

        ConversationAssignment::query()->create([
            'conversation_id' => $row->id,
            'team_id' => $teamId,
            'user_id' => $assigneeId,
            'assigned_by' => $by->id,
            'assigned_at' => $now,
        ]);

        $details = ['team_id' => $teamId, 'user_id' => $assigneeId];

        // Sans ancienne équipe ni ancien responsable, pas de `from` (Q70 §6).
        if ($fromTeamId !== null || $fromUserId !== null) {
            $details['from'] = ['team_id' => $fromTeamId, 'user_id' => $fromUserId];
        }

        $this->activity->record($by, ActivityAction::ConversationAssigned, $row, $details);

        ConversationAssigned::dispatch($row->id, $by->id, $fromTeamId, $fromUserId, $teamId, $assigneeId);
    }
}
