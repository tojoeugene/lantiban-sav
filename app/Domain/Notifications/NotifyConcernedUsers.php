<?php

namespace App\Domain\Notifications;

use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Domain\Tickets\Models\Ticket;
use App\Jobs\Notifications\CreateUserNotification;
use Closure;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seul abonné qui crée des notifications (AD-4, Q62, Q72). Il choisit les
 * destinataires à partir du seul événement et met en file un job par
 * destinataire ; l'accès se vérifie dans le job. L'auteur n'est jamais notifié.
 *
 * Les événements sont publiés après validation : une exception transformerait
 * une action enregistrée en erreur 500. Rien ne sort donc d'ici, ni une file
 * indisponible ni une lecture en échec, et le journal ne reçoit que des
 * identifiants (INV-4).
 */
final class NotifyConcernedUsers
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            ConversationAssigned::class => 'conversationAssigned',
            TicketAssigned::class => 'ticketAssigned',
            TicketCreated::class => 'ticketCreated',
            TicketStatusChanged::class => 'ticketStatusChanged',
            ColleaguesMentioned::class => 'colleaguesMentioned',
        ];
    }

    public function conversationAssigned(ConversationAssigned $event): void
    {
        $this->reassigned(
            NotificationType::ConversationAssigned,
            NotificationType::ConversationUnassigned,
            $event->conversationId,
            $event->byUserId,
            $event->fromUserId,
            $event->toUserId,
        );
    }

    public function ticketAssigned(TicketAssigned $event): void
    {
        $this->reassigned(
            NotificationType::TicketAssigned,
            NotificationType::TicketUnassigned,
            $event->ticketId,
            $event->byUserId,
            $event->fromUserId,
            $event->toUserId,
        );
    }

    /**
     * La création ne publie pas `TicketAssigned` (Q71 §7). Le responsable est
     * lu ici, juste après la validation, et non dans le job : une réaffectation
     * ultérieure ne change pas le destinataire (Q72 §3).
     */
    public function ticketCreated(TicketCreated $event): void
    {
        $this->guarded(['event' => 'ticket.created', 'ticket_id' => $event->ticketId], function () use ($event): void {
            $ticket = Ticket::query()->whereKey($event->ticketId)->first(['id', 'assigned_user_id', 'created_by']);

            if ($ticket === null) {
                return;
            }

            $this->send((string) Str::uuid(), $ticket->assigned_user_id, NotificationType::TicketAssigned, [
                'ticket_id' => $ticket->id,
                'by_user_id' => $ticket->created_by,
            ]);
        });
    }

    public function ticketStatusChanged(TicketStatusChanged $event): void
    {
        $this->guarded(['event' => 'ticket.status_changed', 'ticket_id' => $event->ticketId], function () use ($event): void {
            $ticket = Ticket::query()->whereKey($event->ticketId)->first(['id', 'created_by']);

            if ($ticket === null) {
                return;
            }

            $this->send((string) Str::uuid(), $ticket->created_by, NotificationType::TicketStatusChanged, [
                'ticket_id' => $ticket->id,
                'by_user_id' => $event->byUserId,
                'from' => $event->from,
                'to' => $event->to,
            ]);
        });
    }

    /**
     * Une notification par collègue et par texte, quel que soit le nombre de
     * mentions (Q74). Ni le texte ni son identifiant ne sont transmis.
     */
    public function colleaguesMentioned(ColleaguesMentioned $event): void
    {
        $type = $event->conversationId !== null ? NotificationType::ConversationMentioned : NotificationType::TicketMentioned;
        $data = [$type->elementKey() => (int) ($event->conversationId ?? $event->ticketId), 'by_user_id' => $event->byUserId];
        $eventId = (string) Str::uuid();

        foreach ($event->userIds as $userId) {
            $this->send($eventId, $userId, $type, $data);
        }
    }

    /**
     * Seul un changement de responsable notifie (Q72 §1) : le nouveau, puis
     * l'ancien. Un même événement donne le même identifiant aux deux.
     */
    private function reassigned(
        NotificationType $assigned,
        NotificationType $unassigned,
        int $elementId,
        int $byUserId,
        ?int $fromUserId,
        ?int $toUserId,
    ): void {
        if ($fromUserId === $toUserId) {
            return;
        }

        $eventId = (string) Str::uuid();
        $data = [$assigned->elementKey() => $elementId, 'by_user_id' => $byUserId];

        $this->send($eventId, $toUserId, $assigned, $data);
        $this->send($eventId, $fromUserId, $unassigned, $data);
    }

    /**
     * Un job par destinataire, chacun protégé : l'échec de l'un ne prive pas
     * l'autre.
     *
     * @param  array<string, int|string>  $data
     */
    private function send(string $eventId, ?int $userId, NotificationType $type, array $data): void
    {
        if ($userId === null || $userId === $data['by_user_id']) {
            return;
        }

        $this->guarded(
            [
                'type' => $type->value,
                'event_id' => $eventId,
                'user_id' => $userId,
                $type->elementKey() => $data[$type->elementKey()],
            ],
            function () use ($eventId, $userId, $type, $data): void {
                Bus::dispatch(new CreateUserNotification($eventId, $userId, $type, $data));
            },
        );
    }

    /**
     * Le message de l'exception n'est jamais journalisé (Q72 §4).
     *
     * @param  array<string, int|string>  $context
     */
    private function guarded(array $context, Closure $work): void
    {
        try {
            $work();
        } catch (Throwable) {
            Log::warning('Notification creation failed', $context);
        }
    }
}
