<?php

namespace App\Domain\Realtime\Enums;

/**
 * Noms des événements temps réel (Q49 §2, AD-5). Exporté en TypeScript (AD-11) :
 * le navigateur écoute ces valeurs, il ne les retape jamais.
 */
enum RealtimeEvent: string
{
    case MessageReceived = 'message.received';
    case MessageSendConfirmed = 'message.send_confirmed';
    case MessageSendFailed = 'message.send_failed';
    case NoteAdded = 'message.note_added';
    case ConversationClosed = 'conversation.closed';
    case ConversationReopened = 'conversation.reopened';
    case ConversationPriorityChanged = 'conversation.priority_changed';
    case AttachmentStored = 'attachment.stored';
    case AttachmentFailed = 'attachment.failed';
    case SessionTerminated = 'session.terminated';
    case NotificationCreated = 'notification.created';
    case TicketCreated = 'ticket.created';
    case TicketUpdated = 'ticket.updated';
    case TicketStatusChanged = 'ticket.status_changed';
    case TicketMessagesAdded = 'ticket.messages_added';
    case TicketCommentAdded = 'ticket.comment_added';
    case TicketAssigned = 'ticket.assigned';
    case ConversationAssigned = 'conversation.assigned';
}
