// Fichier généré par `php artisan enums:export` (AD-11) : ne pas modifier à la main.

export const Permission = {
    ConversationsViewAll: 'conversations.view_all',
    ConversationsView: 'conversations.view',
    TicketsViewAll: 'tickets.view_all',
    TicketsView: 'tickets.view',
    CustomersView: 'customers.view',
    CustomersManage: 'customers.manage',
    MessagesReply: 'messages.reply',
    NotesCreate: 'notes.create',
    TicketsCreate: 'tickets.create',
    TicketsUpdate: 'tickets.update',
    TicketsChangeStatus: 'tickets.change_status',
    TicketsComment: 'tickets.comment',
    TicketsAttachMessages: 'tickets.attach_messages',
    ConversationsUpdate: 'conversations.update',
    ConversationsSelfAssign: 'conversations.self_assign',
    TicketsSelfAssign: 'tickets.self_assign',
    TicketsSelfAssignTeam: 'tickets.self_assign_team',
    AssignmentsReassignAll: 'assignments.reassign_all',
    AssignmentsReassignTeam: 'assignments.reassign_team',
    TagsApply: 'tags.apply',
    TagsManage: 'tags.manage',
    CannedResponsesManage: 'canned_responses.manage',
    CannedResponsesUse: 'canned_responses.use',
    WorkloadViewAll: 'workload.view_all',
    WorkloadView: 'workload.view',
    UsersManage: 'users.manage',
    BotsManage: 'bots.manage',
} as const;

export type Permission = (typeof Permission)[keyof typeof Permission];

export const RoleName = {
    Admin: 'admin',
    Supervisor: 'supervisor',
    Agent: 'agent',
    Intervenant: 'intervenant',
    Observer: 'observer',
} as const;

export type RoleName = (typeof RoleName)[keyof typeof RoleName];

export const RoleNameLabels: Record<RoleName, string> = {
    'admin': 'Administrateur',
    'supervisor': 'Superviseur',
    'agent': 'Agent relation client',
    'intervenant': 'Intervenant',
    'observer': 'Observateur',
};

export const BotStatus = {
    Connected: 'connected',
    WebhookError: 'webhook_error',
    TokenRejected: 'token_rejected',
    WebhookNotConfigured: 'webhook_not_configured',
} as const;

export type BotStatus = (typeof BotStatus)[keyof typeof BotStatus];

export const BotStatusLabels: Record<BotStatus, string> = {
    'connected': 'Connecté · webhook actif',
    'webhook_error': 'Webhook non joignable depuis Telegram',
    'token_rejected': 'Token refusé par Telegram',
    'webhook_not_configured': 'Webhook non configuré',
};

export const UpdateStatus = {
    Received: 'received',
    Processed: 'processed',
    Failed: 'failed',
    Ignored: 'ignored',
} as const;

export type UpdateStatus = (typeof UpdateStatus)[keyof typeof UpdateStatus];

export const UpdateStatusLabels: Record<UpdateStatus, string> = {
    'received': 'Reçu',
    'processed': 'Traité',
    'failed': 'En échec',
    'ignored': 'Ignoré',
};

export const ChatType = {
    Private: 'private',
    Group: 'group',
    Supergroup: 'supergroup',
    Channel: 'channel',
} as const;

export type ChatType = (typeof ChatType)[keyof typeof ChatType];

export const ChatTypeLabels: Record<ChatType, string> = {
    'private': 'Privé',
    'group': 'Groupe',
    'supergroup': 'Supergroupe',
    'channel': 'Canal',
};

export const ChatMemberStatus = {
    Creator: 'creator',
    Administrator: 'administrator',
    Member: 'member',
    Restricted: 'restricted',
    Left: 'left',
    Kicked: 'kicked',
} as const;

export type ChatMemberStatus = (typeof ChatMemberStatus)[keyof typeof ChatMemberStatus];

export const ChatMemberStatusLabels: Record<ChatMemberStatus, string> = {
    'creator': 'Propriétaire',
    'administrator': 'Administrateur',
    'member': 'Membre',
    'restricted': 'Restreint',
    'left': 'Parti',
    'kicked': 'Exclu',
};

export const ConversationKind = {
    Private: 'private',
    Group: 'group',
} as const;

export type ConversationKind = (typeof ConversationKind)[keyof typeof ConversationKind];

export const ConversationKindLabels: Record<ConversationKind, string> = {
    'private': 'Privé',
    'group': 'Groupe',
};

export const ConversationStatus = {
    Open: 'open',
    Closed: 'closed',
} as const;

export type ConversationStatus = (typeof ConversationStatus)[keyof typeof ConversationStatus];

export const ConversationStatusLabels: Record<ConversationStatus, string> = {
    'open': 'Ouverte',
    'closed': 'Fermée',
};

export const ConversationPriority = {
    Low: 'low',
    Normal: 'normal',
    High: 'high',
    Urgent: 'urgent',
} as const;

export type ConversationPriority = (typeof ConversationPriority)[keyof typeof ConversationPriority];

export const ConversationPriorityLabels: Record<ConversationPriority, string> = {
    'low': 'Basse',
    'normal': 'Normale',
    'high': 'Haute',
    'urgent': 'Urgente',
};

export const MessageDirection = {
    Incoming: 'incoming',
    Outgoing: 'outgoing',
    Internal: 'internal',
} as const;

export type MessageDirection = (typeof MessageDirection)[keyof typeof MessageDirection];

export const MessageDirectionLabels: Record<MessageDirection, string> = {
    'incoming': 'Entrant',
    'outgoing': 'Sortant',
    'internal': 'Note interne',
};

export const MessageType = {
    Text: 'text',
    Photo: 'photo',
    Document: 'document',
    Video: 'video',
    Audio: 'audio',
    Voice: 'voice',
    VideoNote: 'video_note',
    Animation: 'animation',
    Sticker: 'sticker',
    Location: 'location',
    Venue: 'venue',
    Contact: 'contact',
    Poll: 'poll',
    Dice: 'dice',
    Unsupported: 'unsupported',
} as const;

export type MessageType = (typeof MessageType)[keyof typeof MessageType];

export const MessageTypeLabels: Record<MessageType, string> = {
    'text': 'Texte',
    'photo': 'Photo',
    'document': 'Document',
    'video': 'Vidéo',
    'audio': 'Audio',
    'voice': 'Message vocal',
    'video_note': 'Message vidéo',
    'animation': 'GIF',
    'sticker': 'Autocollant',
    'location': 'Position',
    'venue': 'Lieu',
    'contact': 'Contact',
    'poll': 'Sondage',
    'dice': 'Dé',
    'unsupported': 'Non pris en charge',
};

export const AttachmentStatus = {
    Pending: 'pending',
    Stored: 'stored',
    TooLarge: 'too_large',
    Unsupported: 'unsupported',
    Failed: 'failed',
} as const;

export type AttachmentStatus = (typeof AttachmentStatus)[keyof typeof AttachmentStatus];

export const AttachmentStatusLabels: Record<AttachmentStatus, string> = {
    'pending': 'En attente',
    'stored': 'Enregistré',
    'too_large': 'Trop volumineux',
    'unsupported': 'Non pris en charge',
    'failed': 'Échec',
};

export const SendStatus = {
    Pending: 'pending',
    Sent: 'sent',
    Failed: 'failed',
} as const;

export type SendStatus = (typeof SendStatus)[keyof typeof SendStatus];

export const SendStatusLabels: Record<SendStatus, string> = {
    'pending': 'Envoi en cours…',
    'sent': 'Envoyé',
    'failed': 'Échec de l\'envoi',
};

export const RealtimeEvent = {
    MessageReceived: 'message.received',
    MessageSendConfirmed: 'message.send_confirmed',
    MessageSendFailed: 'message.send_failed',
    NoteAdded: 'message.note_added',
    ConversationClosed: 'conversation.closed',
    ConversationReopened: 'conversation.reopened',
    ConversationPriorityChanged: 'conversation.priority_changed',
    AttachmentStored: 'attachment.stored',
    AttachmentFailed: 'attachment.failed',
    SessionTerminated: 'session.terminated',
    NotificationCreated: 'notification.created',
    TicketCreated: 'ticket.created',
    TicketUpdated: 'ticket.updated',
    TicketStatusChanged: 'ticket.status_changed',
    TicketMessagesAdded: 'ticket.messages_added',
    TicketCommentAdded: 'ticket.comment_added',
    TicketAssigned: 'ticket.assigned',
    ConversationAssigned: 'conversation.assigned',
} as const;

export type RealtimeEvent = (typeof RealtimeEvent)[keyof typeof RealtimeEvent];

export const TicketStatus = {
    New: 'new',
    Open: 'open',
    Pending: 'pending',
    Resolved: 'resolved',
    Closed: 'closed',
} as const;

export type TicketStatus = (typeof TicketStatus)[keyof typeof TicketStatus];

export const TicketStatusLabels: Record<TicketStatus, string> = {
    'new': 'Nouveau',
    'open': 'Ouvert',
    'pending': 'En attente',
    'resolved': 'Résolu',
    'closed': 'Fermé',
};

export const TicketPriority = {
    Low: 'low',
    Normal: 'normal',
    High: 'high',
    Urgent: 'urgent',
} as const;

export type TicketPriority = (typeof TicketPriority)[keyof typeof TicketPriority];

export const TicketPriorityLabels: Record<TicketPriority, string> = {
    'low': 'Basse',
    'normal': 'Normale',
    'high': 'Haute',
    'urgent': 'Urgente',
};

export const TicketListView = {
    Mine: 'mes-tickets',
    Requested: 'mes-demandes',
    Team: 'mon-equipe',
    Unassigned: 'non-affectes',
    Perimeter: 'perimetre',
    All: 'tous',
} as const;

export type TicketListView = (typeof TicketListView)[keyof typeof TicketListView];

export const TicketListViewLabels: Record<TicketListView, string> = {
    'mes-tickets': 'Mes tickets',
    'mes-demandes': 'Mes demandes',
    'mon-equipe': 'Mon équipe',
    'non-affectes': 'Non affectés',
    'perimetre': 'Tout mon périmètre',
    'tous': 'Tous',
};
