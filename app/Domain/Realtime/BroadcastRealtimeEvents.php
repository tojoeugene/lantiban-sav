<?php

namespace App\Domain\Realtime;

use App\Domain\Conversations\Events\ConversationClosed;
use App\Domain\Conversations\Events\ConversationPriorityChanged;
use App\Domain\Conversations\Events\ConversationReopened;
use App\Domain\Conversations\Models\Conversation;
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

    private function toConversation(RealtimeEvent $type, int $id, int $conversationId, bool $list): void
    {
        $this->guarded(
            ['event' => $type->value, 'id' => $id, 'conversation_id' => $conversationId],
            function () use ($type, $id, $conversationId, $list): void {
                $conversation = Conversation::query()->whereKey($conversationId)->first(['id', 'team_id', 'assigned_user_id']);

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

                    if ($conversation->assigned_user_id !== null && $this->assigneeSees($conversation)) {
                        $channels[] = Channels::user($conversation->assigned_user_id);
                    }
                }

                event(new ConversationUpdate($type, $id, $conversationId, $channels));
            },
        );
    }

    /**
     * Une affectation ne suffit pas (Q60 §7) : le canal personnel ne reçoit le
     * signal que si le compte est actif et voit encore la conversation. Un échec
     * de cette vérification écarte le seul canal personnel : les signaux de la
     * conversation et de l'équipe partent quand même.
     */
    private function assigneeSees(Conversation $conversation): bool
    {
        try {
            $assignee = User::query()->whereKey($conversation->assigned_user_id)->first();

            return $assignee !== null && $assignee->is_active && $assignee->can('view', $conversation);
        } catch (Throwable) {
            Log::warning('Realtime assignee check failed', [
                'conversation_id' => $conversation->id,
                'user_id' => $conversation->assigned_user_id,
            ]);

            return false;
        }
    }

    /**
     * Rien ne sort d'un abonné : ni la recherche de la conversation ni la
     * diffusion ne doivent faire échouer l'action, le job d'envoi ou la
     * désactivation (Q49 §3). `event()` et non `broadcast()` : le second diffuse
     * dans un destructeur. Le journal ne reçoit que l'événement et des
     * identifiants : le message de l'exception peut porter l'URL du serveur avec
     * ses paramètres de signature (INV-4).
     *
     * @param  array{event: string, id: int, conversation_id?: int, user_id?: int}  $context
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
