<?php

namespace App\Domain\Identity\Enums;

/**
 * Liste unique des permissions (R17, Q03). Les contrôles côté serveur et la
 * navigation parlent de permissions, jamais de noms de rôle : un nouveau
 * droit s'ajoute ici et dans RolePermissions, nulle part ailleurs.
 */
enum Permission: string
{
    case ConversationsViewAll = 'conversations.view_all';
    case ConversationsView = 'conversations.view';
    case TicketsViewAll = 'tickets.view_all';
    case TicketsView = 'tickets.view';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case MessagesReply = 'messages.reply';
    case NotesCreate = 'notes.create';
    case TicketsCreate = 'tickets.create';
    case TicketsUpdate = 'tickets.update';
    case TicketsChangeStatus = 'tickets.change_status';
    case TicketsComment = 'tickets.comment';
    case TicketsAttachMessages = 'tickets.attach_messages';
    case ConversationsUpdate = 'conversations.update';
    case ConversationsSelfAssign = 'conversations.self_assign';
    case TicketsSelfAssign = 'tickets.self_assign';
    case TicketsSelfAssignTeam = 'tickets.self_assign_team';
    case AssignmentsReassignAll = 'assignments.reassign_all';
    case AssignmentsReassignTeam = 'assignments.reassign_team';
    case TagsApply = 'tags.apply';
    case TagsManage = 'tags.manage';
    case CannedResponsesManage = 'canned_responses.manage';
    case CannedResponsesUse = 'canned_responses.use';
    case WorkloadViewAll = 'workload.view_all';
    case WorkloadView = 'workload.view';
    case UsersManage = 'users.manage';
    case BotsManage = 'bots.manage';
}
