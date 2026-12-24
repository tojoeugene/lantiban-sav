<?php

namespace App\Domain\Notifications\Enums;

/**
 * Types de notification (F15, Q62, Q72). Le navigateur n'en a pas besoin : les
 * phrases sont construites par le serveur.
 */
enum NotificationType: string
{
    case ConversationAssigned = 'conversation.assigned';
    case ConversationUnassigned = 'conversation.unassigned';
    case TicketAssigned = 'ticket.assigned';
    case TicketUnassigned = 'ticket.unassigned';
    case TicketStatusChanged = 'ticket.status_changed';

    /** Clé de `data` qui porte l'identifiant de l'élément concerné. */
    public function elementKey(): string
    {
        return $this->concernsConversation() ? 'conversation_id' : 'ticket_id';
    }

    public function concernsConversation(): bool
    {
        return $this === self::ConversationAssigned || $this === self::ConversationUnassigned;
    }
}
