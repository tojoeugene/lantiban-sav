<?php

use App\Domain\Assignments\AssignmentService;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Realtime\Events\NotificationSignal;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Jobs\Notifications\CreateUserNotification;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * Qui est notifié (E05-REQ-13 à 15, Q62, Q72). La file est `sync` : les jobs
 * s'exécutent dans la requête. « 0 » : ni ligne ni signal.
 */

beforeEach(function () {
    resetTicketNumbers();
    Event::fake([NotificationSignal::class]);
});

/**
 * Lignes et signaux attendus, et aucun autre : nom du compte => types.
 *
 * @param  array<string, User>  $users
 * @param  array<string, list<string>>  $expected
 */
function expectNotified(array $users, array $expected): void
{
    $total = array_sum(array_map(count(...), $expected));

    foreach ($users as $name => $user) {
        expect(notificationTypes($user))->toBe($expected[$name] ?? [], $name);
    }

    expect(Notification::query()->count())->toBe($total);
    Event::assertDispatchedTimes(NotificationSignal::class, $total);
}

/**
 * Change le statut d'un ticket par la route, comme le menu « Statut ».
 */
function putTicketStatus(Ticket $ticket, TicketStatus $status): void
{
    test()->put(route('tickets.status.update', $ticket), ['status' => $status->value])->assertRedirect();
}

it('notifies the agent a supervisor gives a conversation and a ticket to (E05-REQ-13)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $support = $data['teams']['Support'];
    $conversation = $data['conversations']['F'];
    $ticket = $data['tickets']['F'];
    $this->actingAs($sophie);

    putAssignment($conversation, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertRedirect()->assertSessionHasNoErrors();
    putTicketAssignment($ticket, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertRedirect()->assertSessionHasNoErrors();

    expectNotified($data['users'], ['fanja' => ['conversation.assigned', 'ticket.assigned']]);
    expect(Notification::query()->orderBy('id')->pluck('data')->all())->toEqual([
        ['conversation_id' => $conversation->id, 'by_user_id' => $sophie->id],
        ['ticket_id' => $ticket->id, 'by_user_id' => $sophie->id],
    ]);
});

it('notifies nobody of a self-assignment (E05-REQ-13, E05-REQ-16)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['agent']);

    takeConversation($data['conversations']['F'])->assertRedirect()->assertSessionHasNoErrors();
    takeTicket($data['tickets']['F'])->assertRedirect()->assertSessionHasNoErrors();

    expect($data['conversations']['F']->fresh()->assigned_user_id)->toBe($data['users']['agent']->id);
    expectNotified($data['users'], []);
});

it('notifies the former assignee only when the author takes the ticket over (E05-REQ-13)', function () {
    $data = assignmentTickets();
    $sophie = $data['users']['supervisor'];
    $this->actingAs($sophie);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $sophie->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], ['agent' => ['ticket.unassigned']]);
});

it('notifies the assignee chosen at creation, never the creator nor a team (E05-REQ-13)', function (?string $assignee, array $expected) {
    $data = ticketPerimeter();
    $hery = $data['users']['agent'];
    $direction = $data['teams']['Direction'];

    // « Hery pour lui-même » : une équipe dont il est membre.
    $team = $assignee === 'agent' ? $data['teams']['Support'] : $direction;
    $this->actingAs($hery);

    $this->post(route('tickets.store'), [
        'title' => 'Ticket de test',
        'team_id' => $team->id,
        'assigned_user_id' => $assignee === null ? null : $data['users'][$assignee]->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expectNotified($data['users'], $expected);

    if ($expected !== []) {
        expect(Notification::query()->sole()->data)->toEqual(['ticket_id' => Ticket::query()->sole()->id, 'by_user_id' => $hery->id]);
    }
})->with([
    'for Mamy' => ['mamy', ['mamy' => ['ticket.assigned']]],
    'for himself' => ['agent', []],
    'for a team only' => [null, []],
]);

it('notifies no member of a team that receives a ticket without assignee (E05-REQ-13)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['admin']);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])->assertSessionHasNoErrors();

    expect($data['tickets']['F']->fresh()->team_id)->toBe($data['teams']['Logistique']->id);
    expectNotified($data['users'], []);
});

it('notifies an assignee of any role who sees the ticket, and nobody else (E05-REQ-13)', function (string $assignee) {
    $data = assignmentTickets();
    $support = $data['teams']['Support'];
    $support->members()->syncWithoutDetaching([$data['users']['admin']->id]);
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $support->id, 'assigned_user_id' => $data['users'][$assignee]->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], [$assignee => ['ticket.assigned']]);
})->with(['admin', 'lina', 'fanja', 'intervenant', 'observer']);

it('notifies an agent of any replying role given a conversation, and nobody else (E05-REQ-13)', function (string $assignee) {
    $data = assignmentTickets();
    $support = $data['teams']['Support'];
    $support->members()->syncWithoutDetaching([$data['users']['admin']->id]);
    $this->actingAs($data['users']['supervisor']);

    putAssignment($data['conversations']['F'], ['team_id' => $support->id, 'assigned_user_id' => $data['users'][$assignee]->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], [$assignee => ['conversation.assigned']]);
})->with(['admin', 'lina', 'fanja']);

it('notifies both the new assignee and a former one who still sees the ticket (E05-REQ-14)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users']['fanja']->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], ['agent' => ['ticket.unassigned'], 'fanja' => ['ticket.assigned']]);
    expect(Notification::query()->distinct()->count('event_id'))->toBe(1);
});

it('does not notify a former assignee who loses access (E05-REQ-14)', function () {
    $data = assignmentTickets();
    ['lina' => $lina, 'lova' => $lova, 'fanja' => $fanja] = $data['users'];
    $logistique = $data['teams']['Logistique'];
    $ticket = openTicket($data['users']['admin'], $data['teams']['Support'], $fanja);
    $conversation = $data['conversations']['C'];
    $conversation->forceFill(['assigned_user_id' => $fanja->id])->save();
    $this->actingAs($lina);

    putTicketAssignment($ticket, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])->assertSessionHasNoErrors();
    putAssignment($conversation, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], ['lova' => ['ticket.assigned', 'conversation.assigned']]);
});

it('notifies a former assignee who keeps access otherwise (E05-REQ-14)', function (string $former, bool $requester) {
    $data = assignmentTickets();
    ['admin' => $admin, 'lova' => $lova] = $data['users'];
    $support = $data['teams']['Support'];
    $support->members()->syncWithoutDetaching([$admin->id]);
    $holder = $data['users'][$former];
    // Demandeur, membre de la nouvelle équipe (Lina) ou accès global (l'administrateur).
    $ticket = openTicket($requester ? $holder : $data['users']['supervisor'], $support, $holder);
    $this->actingAs($data['users']['lina']->id === $holder->id ? $admin : $data['users']['lina']);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $lova->id])->assertSessionHasNoErrors();

    expectNotified($data['users'], [$former => ['ticket.unassigned'], 'lova' => ['ticket.assigned']]);
})->with([
    'the requester' => ['fanja', true],
    'a member of the new team' => ['lina', false],
    'global access' => ['admin', false],
]);

it('notifies the former assignee when the ticket is left without one (E05-REQ-14)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null])->assertSessionHasNoErrors();

    expectNotified($data['users'], ['agent' => ['ticket.unassigned']]);
});

it('notifies nobody when only the team changes (Q72)', function () {
    $data = assignmentTickets();
    ['admin' => $admin, 'lina' => $lina] = $data['users'];
    $ticket = openTicket($admin, $data['teams']['Support'], $lina);
    $this->actingAs($admin);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $lina->id])->assertSessionHasNoErrors();

    expect($ticket->fresh()->team_id)->toBe($data['teams']['Logistique']->id);
    expectNotified($data['users'], []);
});

it('tells the requester, and only the requester, that the status changed (E05-REQ-15)', function () {
    $data = assignmentTickets();
    ['fanja' => $fanja, 'intervenant' => $ivan, 'agent' => $hery] = $data['users'];
    $ticket = openTicket($fanja, $data['teams']['Support'], $hery);
    $ticket->forceFill(['status' => TicketStatus::Pending])->save();
    $this->actingAs($ivan);

    putTicketStatus($ticket, TicketStatus::Resolved);

    expectNotified($data['users'], ['fanja' => ['ticket.status_changed']]);
    expect(Notification::query()->sole()->data)->toEqual([
        'ticket_id' => $ticket->id,
        'by_user_id' => $ivan->id,
        'from' => 'pending',
        'to' => 'resolved',
    ]);
});

it('says nothing when the requester changes the status or the status does not change (E05-REQ-15, E05-REQ-16)', function (string $actor, TicketStatus $to) {
    $data = assignmentTickets();
    $ticket = openTicket($data['users']['fanja'], $data['teams']['Support'], $data['users']['agent']);
    $ticket->forceFill(['status' => TicketStatus::Pending])->save();
    $this->actingAs($data['users'][$actor]);

    putTicketStatus($ticket, $to);

    expectNotified($data['users'], []);
})->with([
    'the requester herself' => ['fanja', TicketStatus::Resolved],
    'the same status' => ['intervenant', TicketStatus::Pending],
]);

it('notifies a requester of every role (E05-REQ-15)', function (RoleName $role) {
    $data = assignmentTickets();
    $requester = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Demandeur']);
    $ticket = openTicket($requester, $data['teams']['Support']);
    // Le rôle a pu changer depuis la demande.
    $requester->forceFill(['role_id' => Role::idFor($role)])->save();
    $this->actingAs($data['users']['agent']);

    putTicketStatus($ticket, TicketStatus::Resolved);

    expectNotified([...$data['users'], 'requester' => $requester], ['requester' => ['ticket.status_changed']]);
})->with(RoleName::cases());

it('keeps a second identical reassignment as a second event (Q72)', function () {
    $data = assignmentTickets();
    ['agent' => $hery, 'fanja' => $fanja, 'supervisor' => $sophie] = $data['users'];
    $support = $data['teams']['Support'];
    $this->actingAs($sophie);

    foreach ([$fanja, $hery, $fanja] as $to) {
        putTicketAssignment($data['tickets']['T'], ['team_id' => $support->id, 'assigned_user_id' => $to->id])->assertSessionHasNoErrors();
    }

    expectNotified($data['users'], [
        'fanja' => ['ticket.assigned', 'ticket.unassigned', 'ticket.assigned'],
        'agent' => ['ticket.unassigned', 'ticket.assigned', 'ticket.unassigned'],
    ]);
});

it('queues nothing when the surrounding transaction is rolled back (E05-REQ-16)', function () {
    $data = assignmentTickets();
    Bus::fake([CreateUserNotification::class]);
    $service = app(AssignmentService::class);

    expect(fn () => DB::transaction(function () use ($data, $service): void {
        $service->reassignTicket($data['users']['supervisor'], $data['tickets']['T'], $data['teams']['Support'], $data['users']['fanja']->id);

        throw new RuntimeException('rolled back');
    }))->toThrow(RuntimeException::class);

    Bus::assertNotDispatched(CreateUserNotification::class);
    expectNotified($data['users'], []);
});

it('runs the story end to end: dot, opening, status and lost access (Verify)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery, 'intervenant' => $ivan, 'lina' => $lina, 'lova' => $lova] = $data['users'];
    $support = $data['teams']['Support'];
    $ticket = openTicket($sophie, $support);
    $ticket->forceFill(['title' => 'Secret Titre'])->save();

    // Sophie affecte le ticket à Fanja : Fanja voit le point, Hery ne reçoit rien.
    $this->actingAs($sophie);
    putTicketAssignment($ticket, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertSessionHasNoErrors();
    expect(notificationTypes($hery))->toBe([]);

    $this->actingAs($fanja);
    inertiaGet(route('dashboard'))->assertOk()->assertJsonPath('props.navigation.hasUnreadNotifications', true);

    $row = Notification::query()->where('user_id', $fanja->id)->sole();
    $this->post(route('notifications.open', $row->id))->assertRedirect(route('tickets.show', $ticket));
    inertiaGet(route('dashboard'))->assertOk()->assertJsonPath('props.navigation.hasUnreadNotifications', false);

    // La demandeuse apprend le « Résolu » de l'intervenant, pas son propre changement.
    $this->actingAs($ivan);
    putTicketStatus($ticket, TicketStatus::Resolved);
    $this->actingAs($sophie);
    putTicketStatus($ticket, TicketStatus::Open);
    expect(notificationTypes($sophie))->toBe(['ticket.status_changed']);

    // Le ticket change d'équipe : la ligne de Fanja ne montre plus rien de lui.
    $this->actingAs($lina);
    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $lova->id])->assertSessionHasNoErrors();
    $this->actingAs($fanja);

    $rows = inertiaGet(route('notifications.index'))->assertOk()->json('props.notifications.data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['text'])->toBe("Cet élément n'est plus accessible.")
        ->and($rows[0]['detail'])->toBeNull()
        ->and($rows[0]['canOpen'])->toBeFalse()
        ->and(json_encode($rows, JSON_UNESCAPED_UNICODE))->not->toContain('Secret Titre')->not->toContain($ticket->ticket_number);
});
