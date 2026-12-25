<?php

namespace App\Domain\Assignments;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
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
 * (INV-7, R11). La première affectation d'un ticket part de sa création ; les
 * suivantes, comme celles d'une conversation, verrouillent la ligne et y
 * revérifient les droits.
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
            throw new LogicException("`assignTicket` ne sert qu'à la première affectation ; ensuite, `reassignTicket`.");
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
     * Confie un ticket existant à une équipe et, s'il est donné, à un
     * responsable (F11, Q61, Q71). Les droits sont revérifiés sur la ligne
     * verrouillée ; une demande identique n'écrit rien, même si le responsable
     * en place ne peut plus être choisi. `$onlyIfFree` refuse un ticket qui a
     * déjà un responsable, même celui demandé (Q79 §2).
     *
     * @return bool vrai quand l'affectation a changé
     *
     * @throws ModelNotFoundException le ticket n'est plus dans le périmètre
     * @throws AuthorizationException l'équipe actuelle n'est pas réaffectable
     * @throws ValidationException équipe choisie ou responsable refusé, ou ticket déjà pris
     */
    public function reassignTicket(User $by, Ticket $ticket, Team $team, ?int $assigneeId, bool $onlyIfFree = false): bool
    {
        return DB::transaction(function () use ($by, $ticket, $team, $assigneeId, $onlyIfFree): bool {
            $row = $this->lockVisibleTicket($by, $ticket);
            $perimeter = Perimeter::for($by);

            if (! $this->rights->canReassign($by, $row->team_id, $perimeter)) {
                throw new AuthorizationException;
            }

            if (! $this->rights->canReassign($by, $team->id, $perimeter)) {
                throw ValidationException::withMessages(['team_id' => 'Choisissez une de vos équipes.']);
            }

            if ($onlyIfFree && $row->assigned_user_id !== null) {
                throw $this->alreadyAssigned($row->assigned_user_id);
            }

            if ($row->team_id === $team->id && $row->assigned_user_id === $assigneeId) {
                return false;
            }

            if ($assigneeId !== null) {
                $this->ensureCanOwn($team, $assigneeId);
            }

            $this->writeTicket($by, $row, $team->id, $assigneeId);

            return true;
        });
    }

    /**
     * « M'affecter » un ticket (F11, Q61 §3, Q71 §4) : l'équipe est gardée, il
     * faut en être membre, et le ticket ne doit pas avoir de responsable.
     *
     * @return bool vrai quand l'affectation a changé
     *
     * @throws ModelNotFoundException le ticket n'est plus dans le périmètre
     * @throws AuthorizationException pas le droit, pas d'équipe ou pas membre
     * @throws ValidationException déjà affecté à un collègue
     */
    public function selfAssignTicket(User $by, Ticket $ticket): bool
    {
        return DB::transaction(function () use ($by, $ticket): bool {
            $row = $this->lockVisibleTicket($by, $ticket);
            $team = $row->team_id === null ? null : Team::query()->find($row->team_id);

            if ($team === null || ! $this->rights->canSelfAssignTicket($by, $team->id)) {
                throw new AuthorizationException;
            }

            if ($row->assigned_user_id === $by->id) {
                return false;
            }

            if ($row->assigned_user_id !== null) {
                throw $this->alreadyAssigned($row->assigned_user_id);
            }

            $this->ensureCanOwn($team, $by->id);
            $this->writeTicket($by, $row, $team->id, $by->id);

            return true;
        });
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

    private function lockVisibleTicket(User $by, Ticket $ticket): Ticket
    {
        return Ticket::query()->visibleTo($by)->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Refus d'un ticket pris entre-temps (Q61 §3, Q79 §2).
     */
    private function alreadyAssigned(int $userId): ValidationException
    {
        $name = User::query()->whereKey($userId)->value('name');

        // `finish` : un nom qui se termine par un point (« Hery R. ») n'en reçoit pas un second.
        return ValidationException::withMessages(['assignment' => Str::finish("Ce ticket est déjà affecté à {$name}", '.')]);
    }

    /**
     * Responsable d'un ticket : tout membre actif de l'équipe, observateur
     * compris (Q61 §4, Q71 §3).
     *
     * @throws ValidationException
     */
    private function ensureCanOwn(Team $team, int $userId): void
    {
        if (! $team->activeMembers()->whereKey($userId)->exists()) {
            throw ValidationException::withMessages([
                'assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie.",
            ]);
        }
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

        $this->activity->record($by, ActivityAction::ConversationAssigned, $row, $this->details($fromTeamId, $fromUserId, $teamId, $assigneeId));

        ConversationAssigned::dispatch($row->id, $by->id, $fromTeamId, $fromUserId, $teamId, $assigneeId);
    }

    /**
     * Ligne du ticket, lignes d'affectation et historique, dans la transaction
     * de l'appelant (AD-12) ; l'événement part après validation. Seules les
     * colonnes changées sont enregistrées : un statut modifié à côté reste.
     */
    private function writeTicket(User $by, Ticket $row, int $teamId, ?int $assigneeId): void
    {
        $now = now();
        $fromTeamId = $row->team_id;
        $fromUserId = $row->assigned_user_id;

        $row->forceFill(['team_id' => $teamId, 'assigned_user_id' => $assigneeId])->save();

        TicketAssignment::query()
            ->where('ticket_id', $row->id)
            ->whereNull('unassigned_at')
            ->update(['unassigned_at' => $now]);

        TicketAssignment::query()->create([
            'ticket_id' => $row->id,
            'team_id' => $teamId,
            'user_id' => $assigneeId,
            'assigned_by' => $by->id,
            'assigned_at' => $now,
        ]);

        $this->activity->record($by, ActivityAction::TicketAssigned, $row, $this->details($fromTeamId, $fromUserId, $teamId, $assigneeId));

        TicketAssigned::dispatch($row->id, $by->id, $fromTeamId, $fromUserId, $teamId, $assigneeId);
    }

    /**
     * Détails d'une ligne d'historique d'affectation (Q61 §7).
     *
     * @return array<string, mixed>
     */
    private function details(?int $fromTeamId, ?int $fromUserId, int $teamId, ?int $assigneeId): array
    {
        $details = ['team_id' => $teamId, 'user_id' => $assigneeId];

        // Sans ancienne équipe ni ancien responsable, pas de `from` (Q70 §6).
        if ($fromTeamId !== null || $fromUserId !== null) {
            $details['from'] = ['team_id' => $fromTeamId, 'user_id' => $fromUserId];
        }

        return $details;
    }
}
