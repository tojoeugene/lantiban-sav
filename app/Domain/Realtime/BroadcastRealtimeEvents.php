<?php

namespace App\Domain\Realtime;

use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Conversations\Events\ConversationClosed;
use App\Domain\Conversations\Events\ConversationPriorityChanged;
use App\Domain\Conversations\Events\ConversationReopened;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Events\UserDeactivated;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Events\AttachmentFailed;
use App\Domain\Messages\Events\AttachmentStored;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Events\MessageSendFailed;
use App\Domain\Messages\Events\MessageSent;
use App\Domain\Messages\Events\NoteAdded;
use App\Domain\Notifications\Events\NotificationCreated;
use App\Domain\Realtime\Enums\RealtimeEvent;
use App\Domain\Realtime\Events\ConversationUpdate;
use App\Domain\Realtime\Events\NotificationSignal;
use App\Domain\Realtime\Events\SessionTerminated;
use App\Domain\Realtime\Events\TicketUpdate;
use App\Domain\Tickets\Events\TicketCommentAdded;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Events\TicketMessagesAdded;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Domain\Tickets\Events\TicketUpdated;
use App\Domain\Tickets\Models\Ticket;
use Closure;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Seul abonné aux événements du domaine pour le temps réel (Q49 §2) : la
 * table de `subscribe()` fait foi des événements diffusés et de leurs canaux.
 * « Liste » = aussi diffusé sur le canal de l'équipe (ou `conversations.unrouted`
 * sans équipe) et sur celui de l'agent affecté s'il la voit encore (Q60 §7), pour les lignes
 * et le compteur. Une réponse enregistrée ou relancée, un message modifié et une remise à zéro des non-lus ne sont pas
 * diffusés.
 *
 * Tickets (Q63, Q73) : `ticket.*` part sur l'équipe actuelle et sur les canaux
 * personnels du responsable et du demandeur actifs qui voient le ticket, jamais
 * sur un canal de conversation. Une réaffectation (ticket ou conversation) part
 * aussi vers l'ancienne équipe et l'ancien responsable actif, ce seul dernier
 * signal. L'identifiant est celui du commentaire pour `ticket.comment_added`,
 * sinon celui du ticket ou de la conversation.
 *
 * Les événements du domaine sont publiés après validation ; la diffusion est
 * immédiate, avec 2 s de délai maximal, et un échec est journalisé (jamais
 * levé) : il ne doit ni échouer l'action ni transformer un envoi confirmé en
 * erreur (Q49 §3).
 */
final class BroadcastRealtimeEvents
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            MessageReceived::class => 'messageReceived',            // liste : oui
            MessageSent::class => 'messageSent',                    // liste : oui (message.send_confirmed)
            MessageSendFailed::class => 'messageSendFailed',        // liste : non
            NoteAdded::class => 'noteAdded',                        // liste : oui
            ConversationClosed::class => 'conversationClosed',      // liste : oui
            ConversationReopened::class => 'conversationReopened', // liste : oui
            ConversationPriorityChanged::class => 'priorityChanged', // liste : oui
            AttachmentStored::class => 'attachmentStored',          // liste : non
            AttachmentFailed::class => 'attachmentFailed',          // liste : non
            UserDeactivated::class => 'userDeactivated',
            NotificationCreated::class => 'notificationCreated',   // canal personnel seul
            TicketCreated::class => 'ticketCreated',
            TicketUpdated::class => 'ticketUpdated',
            TicketStatusChanged::class => 'ticketStatusChanged',
            TicketMessagesAdded::class => 'ticketMessagesAdded',
            TicketCommentAdded::class => 'ticketCommentAdded',
            TicketAssigned::class => 'ticketAssigned',
            ConversationAssigned::class => 'conversationAssigned',
        ];
    }

    public function messageReceived(MessageReceived $event): void
    {
        $this->toConversation(RealtimeEvent::MessageReceived, $event->messageId, $event->conversationId, true);
    }

    public function messageSent(MessageSent $event): void
    {
        $this->toConversation(RealtimeEvent::MessageSendConfirmed, $event->messageId, $event->conversationId, true);
    }

    public function messageSendFailed(MessageSendFailed $event): void
    {
        $this->toConversation(RealtimeEvent::MessageSendFailed, $event->messageId, $event->conversationId, false);
    }

    public function noteAdded(NoteAdded $event): void
    {
        $this->toConversation(RealtimeEvent::NoteAdded, $event->messageId, $event->conversationId, true);
    }

    public function conversationClosed(ConversationClosed $event): void
    {
        $this->toConversation(RealtimeEvent::ConversationClosed, $event->conversationId, $event->conversationId, true);
    }

    public function conversationReopened(ConversationReopened $event): void
    {
        $this->toConversation(RealtimeEvent::ConversationReopened, $event->conversationId, $event->conversationId, true);
    }

    public function priorityChanged(ConversationPriorityChanged $event): void
    {
        $this->toConversation(RealtimeEvent::ConversationPriorityChanged, $event->conversationId, $event->conversationId, true);
    }

    public function attachmentStored(AttachmentStored $event): void
    {
        $this->toConversation(RealtimeEvent::AttachmentStored, $event->attachmentId, $event->conversationId, false);
    }

    public function attachmentFailed(AttachmentFailed $event): void
    {
        $this->toConversation(RealtimeEvent::AttachmentFailed, $event->attachmentId, $event->conversationId, false);
    }

    public function userDeactivated(UserDeactivated $event): void
    {
        $this->guarded(
            ['event' => RealtimeEvent::SessionTerminated->value, 'id' => $event->userId],
            fn () => event(new SessionTerminated($event->userId)),
        );
    }

    public function notificationCreated(NotificationCreated $event): void
    {
        $this->guarded(
            ['event' => RealtimeEvent::NotificationCreated->value, 'id' => $event->notificationId, 'user_id' => $event->userId],
            fn () => event(new NotificationSignal($event->notificationId, $event->userId)),
        );
    }

    public function ticketCreated(TicketCreated $event): void
    {
        $this->toTicket(RealtimeEvent::TicketCreated, $event->ticketId, $event->ticketId);
    }

    public function ticketUpdated(TicketUpdated $event): void
    {
        $this->toTicket(RealtimeEvent::TicketUpdated, $event->ticketId, $event->ticketId);
    }

    public function ticketStatusChanged(TicketStatusChanged $event): void
    {
        $this->toTicket(RealtimeEvent::TicketStatusChanged, $event->ticketId, $event->ticketId);
    }

    public function ticketMessagesAdded(TicketMessagesAdded $event): void
    {
        $this->toTicket(RealtimeEvent::TicketMessagesAdded, $event->ticketId, $event->ticketId);
    }

    public function ticketCommentAdded(TicketCommentAdded $event): void
    {
        $this->toTicket(RealtimeEvent::TicketCommentAdded, $event->commentId, $event->ticketId);
    }

    /**
     * Équipes et responsables viennent de l'événement, pas de la ligne.
     */
    public function ticketAssigned(TicketAssigned $event): void
    {
        $type = RealtimeEvent::TicketAssigned;
        $context = ['event' => $type->value, 'id' => $event->ticketId, 'ticket_id' => $event->ticketId];

        $this->guarded($context, function () use ($type, $event): void {
            $ticket = $this->ticketRow($event->ticketId);

            if ($ticket === null) {
                return;
            }

            $teams = array_map(
                Channels::teamTickets(...),
                array_filter([$event->toTeamId, $event->fromTeamId], fn (?int $id): bool => $id !== null),
            );

            $recipients = $this->whoSeesTicket($ticket, [$event->toUserId, $ticket->created_by]);

            // L'ancien responsable n'a plus à voir ce ticket pour ce dernier signal (Q73 §2).
            if ($event->fromUserId !== null) {
                $recipients[$event->fromUserId] = fn (User $user): bool => $user->hasPermission(Permission::TicketsView);
            }

            $this->signalTicket($type, $event->ticketId, $event->ticketId, [
                ...$teams,
                ...$this->personalChannels($recipients, 'Realtime recipient check failed', ['ticket_id' => $event->ticketId]),
            ]);
        });
    }

    public function conversationAssigned(ConversationAssigned $event): void
    {
        $type = RealtimeEvent::ConversationAssigned;
        $id = $event->conversationId;

        $this->guarded(
            ['event' => $type->value, 'id' => $id, 'conversation_id' => $id],
            function () use ($type, $event, $id): void {
                $conversation = $this->conversationRow($id);

                if ($conversation === null) {
                    return;
                }

                $recipients = [];

                if ($event->toUserId !== null) {
                    $recipients[$event->toUserId] = fn (User $user): bool => $user->can('view', $conversation);
                }

                if ($event->fromUserId !== null) {
                    $recipients[$event->fromUserId] = fn (User $user): bool => $user->hasPermission(Permission::ConversationsView);
                }

                $channels = [
                    Channels::conversation($id),
                    Channels::teamConversations($event->toTeamId),
                    $event->fromTeamId === null ? Channels::unrouted() : Channels::teamConversations($event->fromTeamId),
                    ...$this->personalChannels($recipients, 'Realtime assignee check failed', ['conversation_id' => $id]),
                ];

                event(new ConversationUpdate($type, $id, $id, array_values(array_unique($channels))));
            },
        );
    }

    private function toTicket(RealtimeEvent $type, int $id, int $ticketId): void
    {
        $this->guarded(
            ['event' => $type->value, 'id' => $id, 'ticket_id' => $ticketId],
            function () use ($type, $id, $ticketId): void {
                $ticket = $this->ticketRow($ticketId);

                if ($ticket === null) {
                    return;
                }

                $recipients = $this->whoSeesTicket($ticket, [$ticket->assigned_user_id, $ticket->created_by]);

                $this->signalTicket($type, $id, $ticketId, [
                    ...($ticket->team_id === null ? [] : [Channels::teamTickets($ticket->team_id)]),
                    ...$this->personalChannels($recipients, 'Realtime recipient check failed', ['ticket_id' => $ticketId]),
                ]);
            },
        );
    }

    private function ticketRow(int $ticketId): ?Ticket
    {
        return Ticket::query()->whereKey($ticketId)->first(['id', 'team_id', 'assigned_user_id', 'created_by']);
    }

    private function conversationRow(int $conversationId): ?Conversation
    {
        return Conversation::query()->whereKey($conversationId)->first(['id', 'team_id', 'assigned_user_id']);
    }

    /**
     * @param  array<int, int|null>  $userIds
     * @return array<int, Closure(User): bool>
     */
    private function whoSeesTicket(Ticket $ticket, array $userIds): array
    {
        $recipients = [];

        foreach ($userIds as $userId) {
            if ($userId !== null) {
                $recipients[$userId] = fn (User $user): bool => $user->can('view', $ticket);
            }
        }

        return $recipients;
    }

    /**
     * @param  array<int, string>  $channels
     */
    private function signalTicket(RealtimeEvent $type, int $id, int $ticketId, array $channels): void
    {
        event(new TicketUpdate($type, $id, $ticketId, array_values(array_unique($channels))));
    }

    private function toConversation(RealtimeEvent $type, int $id, int $conversationId, bool $list): void
    {
        $this->guarded(
            ['event' => $type->value, 'id' => $id, 'conversation_id' => $conversationId],
            function () use ($type, $id, $conversationId, $list): void {
                $conversation = $this->conversationRow($conversationId);

                if ($conversation === null) {
                    return;
                }

                $channels = [Channels::conversation($conversationId)];

                if ($list) {
                    if ($conversation->team_id === null) {
                        // Sans équipe : seul l'accès global voit la ligne (Q49 §13).
                        $channels[] = Channels::unrouted();
                    } else {
                        $channels[] = Channels::teamConversations($conversation->team_id);
                    }

                    if ($conversation->assigned_user_id !== null) {
                        $channels = [...$channels, ...$this->personalChannels(
                            [$conversation->assigned_user_id => fn (User $user): bool => $user->can('view', $conversation)],
                            'Realtime assignee check failed',
                            ['conversation_id' => $conversation->id],
                        )];
                    }
                }

                event(new ConversationUpdate($type, $id, $conversationId, $channels));
            },
        );
    }

    /**
     * Une affectation ou une demande ne suffit pas (Q60 §7) : le canal personnel
     * ne reçoit le signal que si le compte est actif et passe la règle donnée.
     * Un échec de cette vérification écarte le seul canal personnel : les autres
     * signaux partent quand même.
     *
     * @param  array<int, Closure(User): bool>  $recipients  règle par identifiant de compte
     * @param  array{ticket_id?: int, conversation_id?: int}  $context
     * @return list<string>
     */
    private function personalChannels(array $recipients, string $failure, array $context): array
    {
        $channels = [];

        foreach ($recipients as $userId => $allowed) {
            try {
                $user = User::query()->whereKey($userId)->first();

                if ($user !== null && $user->is_active && $allowed($user)) {
                    $channels[] = Channels::user($userId);
                }
            } catch (Throwable) {
                Log::warning($failure, [...$context, 'user_id' => $userId]);
            }
        }

        return $channels;
    }

    /**
     * Rien ne sort d'un abonné : ni la recherche de la conversation ni la
     * diffusion ne doivent faire échouer l'action, le job d'envoi ou la
     * désactivation (Q49 §3). `event()` et non `broadcast()` : le second diffuse
     * dans un destructeur. Le journal ne reçoit que l'événement et des
     * identifiants : le message de l'exception peut porter l'URL du serveur avec
     * ses paramètres de signature (INV-4).
     *
     * @param  array{event: string, id: int, ticket_id?: int, conversation_id?: int, user_id?: int}  $context
     */
    private function guarded(array $context, Closure $work): void
    {
        try {
            $work();
        } catch (Throwable) {
            Log::warning('Realtime broadcast failed', $context);
        }
    }
}
