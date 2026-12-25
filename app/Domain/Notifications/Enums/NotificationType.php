<?php

namespace App\Domain\Notifications\Enums;

/**
 * Types de notification (F15, Q62, Q72, Q74). Le navigateur n'en a pas besoin : les
 * phrases sont construites par le serveur.
 */
enum NotificationType: string
{
    case ConversationAssigned = 'conversation.assigned';
    case ConversationUnassigned = 'conversation.unassigned';
    case TicketAssigned = 'ticket.assigned';
    case TicketUnassigned = 'ticket.unassigned';
    case TicketStatusChanged = 'ticket.status_changed';
    case ConversationMentioned = 'conversation.mentioned';
    case TicketMentioned = 'ticket.mentioned';

    /** Clé de `data` qui porte l'identifiant de l'élément concerné. */
    public function elementKey(): string
    {
        return $this->concernsConversation() ? 'conversation_id' : 'ticket_id';
    }

    public function concernsConversation(): bool
    {
        return match ($this) {
            self::ConversationAssigned, self::ConversationUnassigned, self::ConversationMentioned => true,
            self::TicketAssigned, self::TicketUnassigned, self::TicketStatusChanged, self::TicketMentioned => false,
        };
    }
}
