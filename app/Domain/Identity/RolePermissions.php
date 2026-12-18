<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;

/**
 * La seule table rôle → permissions de l'application (R17, Q03, AD-3).
 * Les permissions ne sont jamais stockées en base : seul `users.role_id` l'est.
 */
final class RolePermissions
{
    /**
     * @return list<Permission>
     */
    public static function for(RoleName $role): array
    {
        return match ($role) {
            // L'administrateur a tout, sauf les variantes « son équipe » : il a
            // déjà la variante globale correspondante (R17).
            RoleName::Admin => array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => ! in_array($permission, [
                    Permission::TicketsSelfAssignTeam,
                    Permission::AssignmentsReassignTeam,
                ], true),
            )),
            RoleName::Supervisor => [
                Permission::ConversationsView,
                Permission::TicketsView,
                Permission::CustomersView,
                Permission::CustomersManage,
                Permission::MessagesReply,
                Permission::NotesCreate,
                Permission::TicketsCreate,
                Permission::TicketsUpdate,
                Permission::TicketsChangeStatus,
                Permission::TicketsComment,
                Permission::TicketsAttachMessages,
                Permission::ConversationsUpdate,
                Permission::ConversationsSelfAssign,
                Permission::TicketsSelfAssign,
                Permission::AssignmentsReassignTeam,
                Permission::TagsApply,
                Permission::TagsManage,
                Permission::CannedResponsesManage,
                Permission::CannedResponsesUse,
                Permission::WorkloadView,
            ],
            RoleName::Agent => [
                Permission::ConversationsView,
                Permission::TicketsView,
                Permission::CustomersView,
                Permission::CustomersManage,
                Permission::MessagesReply,
                Permission::NotesCreate,
                Permission::TicketsCreate,
                Permission::TicketsUpdate,
                Permission::TicketsChangeStatus,
                Permission::TicketsComment,
                Permission::TicketsAttachMessages,
                Permission::ConversationsUpdate,
                Permission::ConversationsSelfAssign,
                Permission::TicketsSelfAssignTeam,
                Permission::TagsApply,
                Permission::CannedResponsesUse,
            ],
            RoleName::Intervenant => [
                Permission::TicketsView,
                Permission::CustomersView,
                Permission::TicketsChangeStatus,
                Permission::TicketsComment,
                Permission::TicketsSelfAssignTeam,
            ],
            RoleName::Observer => [
                Permission::ConversationsView,
                Permission::TicketsView,
                Permission::CustomersView,
            ],
        };
    }

    public static function allows(RoleName $role, Permission $permission): bool
    {
        return in_array($permission, self::for($role), true);
    }
}
