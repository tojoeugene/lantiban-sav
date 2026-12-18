<?php

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RolePermissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * La matrice R17 (docs/02), une ligne par permission, dans l'ordre des
 * colonnes admin, supervisor, agent, intervenant, observer. Écrite d'après la
 * matrice du document, pas d'après RolePermissions : « Oui » et « Périmètre »
 * donnent la même permission, l'étendue vient de Perimeter et de `*.view_all`.
 *
 * @return array<string, array{0: Permission, 1: list<bool>}>
 */
function r17Matrix(): array
{
    return [
        // Voir conversations et notes internes : Tout / périmètre / périmètre / Non / périmètre
        'conversations.view_all' => [Permission::ConversationsViewAll, [true, false, false, false, false]],
        'conversations.view' => [Permission::ConversationsView, [true, true, true, false, true]],
        // Voir tickets, messages liés, commentaires, pièces jointes, historique
        'tickets.view_all' => [Permission::TicketsViewAll, [true, false, false, false, false]],
        'tickets.view' => [Permission::TicketsView, [true, true, true, true, true]],
        // Voir clients et participants : tout le monde (Q04)
        'customers.view' => [Permission::CustomersView, [true, true, true, true, true]],
        // Créer un client ou lier une identité Telegram
        'customers.manage' => [Permission::CustomersManage, [true, true, true, false, false]],
        'messages.reply' => [Permission::MessagesReply, [true, true, true, false, false]],
        'notes.create' => [Permission::NotesCreate, [true, true, true, false, false]],
        'tickets.create' => [Permission::TicketsCreate, [true, true, true, false, false]],
        'tickets.update' => [Permission::TicketsUpdate, [true, true, true, false, false]],
        'tickets.change_status' => [Permission::TicketsChangeStatus, [true, true, true, true, false]],
        'tickets.comment' => [Permission::TicketsComment, [true, true, true, true, false]],
        'tickets.attach_messages' => [Permission::TicketsAttachMessages, [true, true, true, false, false]],
        'conversations.update' => [Permission::ConversationsUpdate, [true, true, true, false, false]],
        'conversations.self_assign' => [Permission::ConversationsSelfAssign, [true, true, true, false, false]],
        // S'affecter un ticket non affecté : Oui / périmètre / son équipe / son équipe / Non
        'tickets.self_assign' => [Permission::TicketsSelfAssign, [true, true, false, false, false]],
        'tickets.self_assign_team' => [Permission::TicketsSelfAssignTeam, [false, false, true, true, false]],
        // Réaffecter : Oui / dans ses équipes / Non / Non / Non
        'assignments.reassign_all' => [Permission::AssignmentsReassignAll, [true, false, false, false, false]],
        'assignments.reassign_team' => [Permission::AssignmentsReassignTeam, [false, true, false, false, false]],
        'tags.apply' => [Permission::TagsApply, [true, true, true, false, false]],
        // Gérer les tags et réponses prédéfinies : Oui / Oui / Non (utilise) / Non / Non
        'tags.manage' => [Permission::TagsManage, [true, true, false, false, false]],
        'canned_responses.manage' => [Permission::CannedResponsesManage, [true, true, false, false, false]],
        'canned_responses.use' => [Permission::CannedResponsesUse, [true, true, true, false, false]],
        // Voir la charge : toutes les équipes / ses équipes / Non / Non / Non
        'workload.view_all' => [Permission::WorkloadViewAll, [true, false, false, false, false]],
        'workload.view' => [Permission::WorkloadView, [true, true, false, false, false]],
        // Gérer utilisateurs, équipes, rôles, bots : admin seulement
        'users.manage' => [Permission::UsersManage, [true, false, false, false, false]],
        'bots.manage' => [Permission::BotsManage, [true, false, false, false, false]],
    ];
}

/**
 * @return array<string, array{0: RoleName, 1: Permission, 2: bool}>
 */
function r17Cells(): array
{
    $roles = [RoleName::Admin, RoleName::Supervisor, RoleName::Agent, RoleName::Intervenant, RoleName::Observer];
    $cells = [];

    foreach (r17Matrix() as $name => [$permission, $flags]) {
        foreach ($roles as $index => $role) {
            $cells["{$role->value} · {$name}"] = [$role, $permission, $flags[$index]];
        }
    }

    return $cells;
}

it('knows exactly the five roles of R17', function () {
    expect(array_map(fn (RoleName $role) => $role->value, RoleName::cases()))
        ->toBe(['admin', 'supervisor', 'agent', 'intervenant', 'observer'])
        ->and(RoleName::Agent->label())->toBe('Agent relation client');
});

it('lists every permission in the R17 matrix, and nothing else', function () {
    $matrixPermissions = array_values(array_map(fn (array $row) => $row[0], r17Matrix()));

    expect(array_map(fn (Permission $permission) => $permission->value, $matrixPermissions))
        ->toEqualCanonicalizing(array_map(fn (Permission $permission) => $permission->value, Permission::cases()));
});

it('grants the R17 matrix cell', function (RoleName $role, Permission $permission, bool $expected) {
    expect(RolePermissions::allows($role, $permission))->toBe($expected);
})->with(r17Cells());

it('exposes the same decision through the gates', function (RoleName $role, Permission $permission, bool $expected) {
    $user = User::factory()->withRole($role)->create();

    expect(Gate::forUser($user)->allows($permission->value))->toBe($expected)
        ->and($user->hasPermission($permission))->toBe($expected);
})->with(r17Cells());

it('lists no permission twice for a role', function (RoleName $role) {
    $permissions = RolePermissions::for($role);

    expect($permissions)->toBe(array_values(array_unique($permissions, SORT_REGULAR)));
})->with(RoleName::cases());

it('stores only the role of each user, never permissions', function () {
    expect(Schema::getColumnListing('roles'))->toBe(['id', 'name'])
        ->and(Schema::getColumnListing('users'))->not->toContain('permissions')
        ->and(Schema::hasTable('permissions'))->toBeFalse()
        ->and(Schema::hasTable('role_permissions'))->toBeFalse()
        ->and(Schema::hasTable('permission_role'))->toBeFalse();
});
