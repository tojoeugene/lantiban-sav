<?php

namespace App\Domain\Activity\Enums;

/**
 * Actions inscrites à l'historique (F18, docs/04) : `<sujet>.<verbe_au_passé>`.
 */
enum ActivityAction: string
{
    case MessageSent = 'message.sent';
    case MessageRetried = 'message.retried';
    case NoteAdded = 'message.note_added';
    case ConversationClosed = 'conversation.closed';
    case ConversationReopened = 'conversation.reopened';
    case ConversationPriorityChanged = 'conversation.priority_changed';
    case ConversationAssigned = 'conversation.assigned';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case CustomerIdentityLinked = 'customer.identity_linked';
    case CustomerIdentityUnlinked = 'customer.identity_unlinked';
    case TicketCreated = 'ticket.created';
    case TicketAssigned = 'ticket.assigned';
    case TicketMessagesAdded = 'ticket.messages_added';
    case TicketUpdated = 'ticket.updated';
    case TicketStatusChanged = 'ticket.status_changed';
    case TicketCommentAdded = 'ticket.comment_added';
    // Tags (Q66) : `<alias du sujet>.tag_added` et `.tag_removed`, avec l'identifiant et le nom du tag.
    case ConversationTagAdded = 'conversation.tag_added';
    case ConversationTagRemoved = 'conversation.tag_removed';
    case CustomerTagAdded = 'customer.tag_added';
    case CustomerTagRemoved = 'customer.tag_removed';
    case ParticipantTagAdded = 'participant.tag_added';
    case ParticipantTagRemoved = 'participant.tag_removed';
    case TicketTagAdded = 'ticket.tag_added';
    case TicketTagRemoved = 'ticket.tag_removed';
}
