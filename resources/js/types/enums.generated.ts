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
