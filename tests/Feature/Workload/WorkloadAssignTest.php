<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * « Affecter à… » depuis la charge (E05-REQ-56, Q79) : l'affectation partagée,
 * qui ne vaut que pour un ticket encore sans responsable.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-19 09:00:00', 'UTC'));
});

/**
 * La demande de l'écran `/charge`.
 */
function assignFromWorkload(Ticket $ticket, Team $team, int $userId): TestResponse
{
    return test()->from(route('workload', ['equipe' => $team->id]))->put(route('tickets.assignment.update', $ticket), [
        'team_id' => $team->id,
        'assigned_user_id' => $userId,
        'only_if_free' => true,
    ]);
}

/**
 * Props de la charge de l'équipe.
 *
 * @return array<string, mixed>
 */
function loadOf(Team $team): array
{
    return inertiaGet(route('workload', ['equipe' => $team->id]))->assertOk()->json('props');
}

/**
 * Rien n'a été écrit depuis la mise en place.
 */
function expectNothingWritten(Ticket $ticket, ?int $assigneeId, int $lines = 1): void
{
    expect($ticket->fresh()->assigned_user_id)->toBe($assigneeId)
        ->and(ticketAssignmentLines($ticket))->toHaveCount($lines)
        ->and(ActivityLog::query()->count())->toBe(0);
}

it('gives a free ticket to Fanja, who is counted and notified; an agent gets 403 (E05-REQ-56)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    $support = $data['teams']['Support'];
    $ticket = $data['tickets']['F'];
    $ticket->forceFill(['ticket_number' => 'SAV-000126'])->save();

    $this->actingAs($sophie);
    $before = loadOf($support);
    $fanjaBefore = collect($before['members'])->firstWhere('id', $fanja->id)['counts'];
    expect(array_column($before['unassigned']['rows'], 'number'))->toBe(['SAV-000126'])
        ->and($fanjaBefore['total']['count'])->toBe(0);

    assignFromWorkload($ticket, $support, $fanja->id)
        ->assertRedirect(route('workload', ['equipe' => $support->id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ticket SAV-000126 affecté à Fanja.']);

    $after = loadOf($support);
    $counts = collect($after['members'])->firstWhere('id', $fanja->id)['counts'];
    expect($counts['total']['count'])->toBe(1)
        ->and($counts['new']['count'])->toBe(1)
        ->and(openedTotal($counts['total']['url']))->toBe(1)
        ->and($after['unassigned']['total'])->toBe(0)
        ->and($after['unassigned']['rows'])->toBe([]);

    [$old, $new] = ticketAssignmentLines($ticket)->all();
    expect(ticketAssignmentLines($ticket))->toHaveCount(2)
        ->and($old->unassigned_at)->not->toBeNull()
        ->and([$new->user_id, $new->assigned_by, $new->unassigned_at])->toBe([$fanja->id, $sophie->id, null]);

    $log = ActivityLog::query()->sole();
    expect([$log->user_id, $log->action, $log->subject_id])->toBe([$sophie->id, 'ticket.assigned', $ticket->id])
        ->and(notificationTypes($fanja))->toBe(['ticket.assigned']);

    $this->actingAs($hery);
    $this->get(route('workload'))->assertForbidden();
});

it('refuses a ticket taken meanwhile, even by the chosen member, and writes nothing (E05-REQ-56, Q79)', function (string $holder, string $message) {
    $data = assignmentTickets();
    ['users' => $users, 'teams' => $teams] = $data;
    $ticket = $data['tickets']['F'];
    // La ligne s'affichait libre ; un responsable est posé entre-temps.
    $ticket->forceFill(['assigned_user_id' => $users[$holder]->id])->save();
    $this->actingAs($users['supervisor']);

    assignFromWorkload($ticket, $teams['Support'], $users['fanja']->id)
        ->assertRedirect(route('workload', ['equipe' => $teams['Support']->id]))
        ->assertSessionHasErrors(['assignment' => $message])
        ->assertSessionMissing('inertia.flash_data.toast');

    expectNothingWritten($ticket, $users[$holder]->id);
    expect(notificationTypes($users['fanja']))->toBe([])
        ->and(loadOf($teams['Support'])['unassigned']['rows'])->toBe([]);
})->with([
    'another member' => ['agent', 'Ce ticket est déjà affecté à Hery R.'],
    'the chosen one' => ['fanja', 'Ce ticket est déjà affecté à Fanja.'],
]);

it('refuses a member gone meanwhile with the message of the service (E05-REQ-56)', function (Closure $leave) {
    $data = assignmentTickets();
    ['users' => $users, 'teams' => $teams] = $data;
    $ticket = $data['tickets']['F'];
    $leave($users['fanja'], $teams['Support']);
    $this->actingAs($users['supervisor']);

    assignFromWorkload($ticket, $teams['Support'], $users['fanja']->id)
        ->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);

    expectNothingWritten($ticket, null);
})->with([
    'disabled' => [fn ($member) => $member->forceFill(['is_active' => false])->save()],
    'removed' => [fn ($member, Team $team) => $team->members()->detach($member)],
]);

it('keeps « Affecter » of the ticket page as it was: the holder is replaced (Q70, Q71)', function (array $extra) {
    $data = assignmentTickets();
    ['users' => $users, 'teams' => $teams] = $data;
    $ticket = $data['tickets']['T'];
    $this->actingAs($users['supervisor']);

    putTicketAssignment($ticket, ['team_id' => $teams['Support']->id, 'assigned_user_id' => $users['fanja']->id, ...$extra])
        ->assertSessionHasNoErrors();

    expect($ticket->fresh()->assigned_user_id)->toBe($users['fanja']->id);
})->with([
    'without the field' => [[]],
    'field at false' => [['only_if_free' => false]],
]);
