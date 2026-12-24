<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Actions\ChangeTicketStatus;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * « Affecter » et « Réaffecter » un ticket (F11, F18, R16, R17, Q61, Q71).
 */

/**
 * Rien n'a été écrit sur le ticket : sa seule ligne ouverte, aucun historique.
 */
function expectTicketUntouched(Ticket $ticket, int $teamId, ?int $assigneeId): void
{
    $fresh = $ticket->fresh();

    expect($fresh->team_id)->toBe($teamId)
        ->and($fresh->assigned_user_id)->toBe($assigneeId)
        ->and(ticketAssignmentLines($ticket))->toHaveCount(1)
        ->and(ticketAssignmentLines($ticket)->sole()->unassigned_at)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
}

/**
 * `T` intact : Support, Hery R.
 *
 * @param  array<string, mixed>  $data  résultat de `assignmentTickets()`
 */
function expectTUntouched(array $data): void
{
    expectTicketUntouched($data['tickets']['T'], $data['teams']['Support']->id, $data['users']['agent']->id);
}

it('reassigns a ticket and keeps both lines (E05-REQ-07, E05-REQ-11)', function () {
    Event::fake([TicketAssigned::class]);
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    $support = $data['teams']['Support'];
    $ticket = $data['tickets']['T'];
    $this->actingAs($sophie);

    putTicketAssignment($ticket, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])
        ->assertRedirect(route('tickets.show', $ticket))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => "Ticket {$ticket->ticket_number} affecté à Fanja."]);

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.ticket');
    expect($props['team']['name'])->toBe('Support')
        ->and($props['assignee']['name'])->toBe('Fanja');

    [$old, $new] = ticketAssignmentLines($ticket)->all();
    expect(ticketAssignmentLines($ticket))->toHaveCount(2)
        ->and($old->unassigned_at?->equalTo($new->assigned_at))->toBeTrue()
        ->and($new->unassigned_at)->toBeNull()
        ->and([$new->team_id, $new->user_id, $new->assigned_by])->toBe([$support->id, $fanja->id, $sophie->id]);

    $log = ActivityLog::query()->sole();
    expect([$log->user_id, $log->action, $log->subject_type, $log->subject_id])->toBe([$sophie->id, 'ticket.assigned', 'ticket', $ticket->id])
        ->and($log->details)->toEqual([
            'team_id' => $support->id,
            'user_id' => $fanja->id,
            'from' => ['team_id' => $support->id, 'user_id' => $hery->id],
        ]);

    Event::assertDispatchedTimes(TicketAssigned::class, 1);
    Event::assertDispatched(TicketAssigned::class, fn (TicketAssigned $event): bool => [
        $event->ticketId, $event->byUserId, $event->fromTeamId, $event->fromUserId, $event->toTeamId, $event->toUserId,
    ] === [$ticket->id, $sophie->id, $support->id, $hery->id, $support->id, $fanja->id]);
});

it('moves a ticket to another team without an assignee and names the team (E05-REQ-07)', function () {
    $data = assignmentTickets();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['lina']);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => "Ticket {$ticket->ticket_number} affecté à Logistique."]);

    expect($ticket->fresh()->team_id)->toBe($data['teams']['Logistique']->id)
        ->and($ticket->fresh()->assigned_user_id)->toBeNull();
});

it('changes neither status, priority, due date, requester, linked messages nor the conversation (E05-REQ-07)', function () {
    $data = assignmentTickets();
    $ticket = $data['tickets']['T'];
    $conversation = $data['conversations']['C'];
    $message = Message::factory()->for($conversation)->create();
    DB::table('tickets')->where('id', $ticket->id)->update([
        'conversation_id' => $conversation->id,
        'status' => TicketStatus::Resolved->value,
        'priority' => TicketPriority::High->value,
        'due_at' => '2026-12-20',
        'resolved_at' => now()->subDay(),
    ]);
    linkTicketMessages($ticket, [$message]);
    $row = fn (): array => (array) DB::table('tickets')->find($ticket->id);
    $kept = fn (): array => array_intersect_key($row(), array_flip(['status', 'priority', 'due_at', 'resolved_at', 'closed_at', 'created_by', 'conversation_id', 'title']));
    $before = $kept();
    $conversationRow = (array) DB::table('conversations')->find($conversation->id);
    $links = DB::table('ticket_messages')->get()->all();
    $this->actingAs($data['users']['lina']);
    $this->travel(5)->minutes();

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $data['users']['lova']->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($row()['team_id'])->toBe($data['teams']['Logistique']->id)
        ->and($kept())->toBe($before)
        ->and((array) DB::table('conversations')->find($conversation->id))->toBe($conversationRow)
        ->and(DB::table('ticket_messages')->get()->all())->toEqual($links);
});

it('offers the teams of the rights with all their active members (E05-REQ-07)', function (string $who, array $teams, bool $assign) {
    $data = assignmentTickets();
    Team::query()->create(['name' => 'Direction']);
    $this->actingAs($data['users'][$who]);

    $props = inertiaGet(route('tickets.show', $data['tickets']['F']))->assertOk()->json('props');
    $options = $props['assignmentTeams'];

    expect(array_column($options, 'name'))->toBe($teams)
        ->and($props['can']['assign'])->toBe($assign);

    $members = [
        'Direction' => [],
        'Logistique' => ['Lina', 'Lova'],
        'Support' => ['Fanja', 'Hery R.', 'Ivan Intervenant', 'Lina', 'Olivia Observatrice', 'Sophie Superviseur'],
    ];

    foreach ($options as $option) {
        expect(array_column($option['members'], 'name'))->toBe($members[$option['name']]);
    }
})->with([
    'supervisor of one team' => ['supervisor', ['Support'], true],
    'supervisor of two teams' => ['lina', ['Logistique', 'Support'], true],
    'administrator' => ['admin', ['Direction', 'Logistique', 'Support'], true],
    'agent' => ['agent', [], false],
]);

it('accepts an observer as assignee, who still cannot change the status nor comment (E05-REQ-07, Q71)', function () {
    $data = assignmentTickets();
    $olivia = $data['users']['observer'];
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $olivia->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($ticket->fresh()->assigned_user_id)->toBe($olivia->id);

    $this->actingAs($olivia);
    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])->assertForbidden();
    storeTicketComment($ticket)->assertForbidden();
});

it('refuses an assignee outside the chosen team (E05-REQ-09)', function (Closure $assignee) {
    $data = assignmentTickets();
    $this->actingAs($data['users']['lina']);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $assignee($data)])
        ->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);

    expectTUntouched($data);
})->with([
    'member of another team' => [fn (array $data): int => $data['users']['lova']->id],
    'deactivated member' => [fn (array $data): int => $data['users']['ancien']->id],
    'unknown id' => [fn (array $data): int => 999_999],
    'not a number' => [fn (array $data): string => 'abc'],
    'a list' => [fn (array $data): array => []],
]);

it('follows the role matrix on a free and an assigned ticket, before any validation (E05-REQ-10)', function (string $who, int $status, string $key) {
    $data = assignmentTickets();
    $ticket = $data['tickets'][$key];
    $target = $data['users']['fanja']->id;
    $previous = $ticket->assigned_user_id;
    $this->actingAs($data['users'][$who]);

    if ($status === 403) {
        putTicketAssignment($ticket, ['team_id' => 'abc', 'assigned_user_id' => 'abc'])->assertForbidden();
    }

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $target])
        ->assertStatus($status);

    expect(ticketAssignmentLines($ticket))->toHaveCount($status === 302 ? 2 : 1)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 1 : 0)
        ->and($ticket->fresh()->assigned_user_id)->toBe($status === 302 ? $target : $previous);
})->with([
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 403],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
])->with(['free' => 'F', 'assigned' => 'T']);

it('refuses a ticket of a team that is not the supervisor\'s, even when visible (E05-REQ-10)', function (bool $assignedToHer) {
    $data = assignmentTickets();
    $sophie = $data['users']['supervisor'];
    $ticket = $data['tickets']['D'];

    if ($assignedToHer) {
        DB::table('tickets')->where('id', $ticket->id)->update(['assigned_user_id' => $sophie->id]);
    }

    $this->actingAs($sophie);
    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');
    expect($props['can']['assign'])->toBeFalse()
        ->and($props['assignmentTeams'])->toBe([]);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null])->assertForbidden();

    expectTicketUntouched($ticket, $data['teams']['Logistique']->id, $assignedToHer ? $sophie->id : null);
})->with(['as requester' => false, 'as assignee' => true]);

it('refuses a target team that is not the supervisor\'s (E05-REQ-10)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])
        ->assertSessionHasErrors(['team_id' => 'Choisissez une de vos équipes.']);

    expectTUntouched($data);
});

it('refuses a bad team under its field (E05-REQ-10)', function (array $body) {
    $data = assignmentTickets();
    $this->actingAs($data['users']['lina']);

    putTicketAssignment($data['tickets']['T'], $body)->assertSessionHasErrors(['team_id' => 'Choisissez une équipe.']);

    expectTUntouched($data);
})->with([
    'no team' => [['assigned_user_id' => null]],
    'not a number' => [['team_id' => 'abc']],
    'unknown team' => [['team_id' => 999_999]],
]);

it('answers 404 outside the perimeter, after the permission (E05-REQ-10)', function () {
    $data = assignmentTickets();
    $body = ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null];
    // Ticket de Logistique que personne de Support ne voit.
    $foreign = openTicket($data['users']['admin'], $data['teams']['Logistique']);

    $this->actingAs($data['users']['lova']);
    takeTicket($data['tickets']['F'])->assertNotFound();
    $this->actingAs($data['users']['supervisor']);
    putTicketAssignment($foreign, $body)->assertNotFound();
    $this->put('/tickets/999999/affectation', $body)->assertNotFound();
    $this->post('/tickets/999999/affectation/moi')->assertNotFound();
    $this->actingAs($data['users']['agent']);
    putTicketAssignment($foreign, $body)->assertForbidden();
    $this->actingAs($data['users']['observer']);
    takeTicket($foreign)->assertForbidden();

    expect(ticketAssignmentLines($foreign))->toHaveCount(1)
        ->and(ticketAssignmentLines($data['tickets']['F']))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('writes nothing for a request that changes nothing, even if the assignee can no longer be chosen (E05-REQ-11)', function () {
    Event::fake([TicketAssigned::class]);
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    $support = $data['teams']['Support'];
    $ticket = $data['tickets']['T'];
    $updatedAt = $ticket->fresh()->updated_at;
    $same = ['team_id' => $support->id, 'assigned_user_id' => $hery->id];
    $this->travel(5)->minutes();

    $expectSilent = function () use ($ticket, $same): void {
        putTicketAssignment($ticket, $same)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('inertia.flash_data.toast');
    };

    $this->actingAs($data['users']['lina']);
    $expectSilent();
    $hery->forceFill(['is_active' => false])->save();
    $expectSilent();
    $hery->forceFill(['is_active' => true])->save();
    $support->members()->detach($hery->id);
    $expectSilent();
    $support->members()->attach($hery->id);

    $this->actingAs($hery);
    takeTicket($ticket)
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('inertia.flash_data.toast');

    expectTUntouched($data);
    expect($ticket->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
    Event::assertNotDispatched(TicketAssigned::class);
});

it('records the value it replaces, even with a model loaded before (E05-REQ-11)', function () {
    $data = assignmentTickets();
    ['lina' => $lina, 'fanja' => $fanja, 'lova' => $lova] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $stale = Ticket::query()->findOrFail($data['tickets']['F']->id);
    $service = app(AssignmentService::class);

    expect($service->reassignTicket($lina, $stale, $support, $fanja->id))->toBeTrue()
        ->and($service->reassignTicket($lina, $stale, $logistique, $lova->id))->toBeTrue();

    [, $first, $second] = ticketAssignmentLines($stale)->all();
    expect(ticketAssignmentLines($stale))->toHaveCount(3)
        ->and($first->unassigned_at?->equalTo($second->assigned_at))->toBeTrue()
        ->and($second->unassigned_at)->toBeNull()
        ->and(ActivityLog::query()->orderByDesc('id')->firstOrFail()->details['from'])->toEqual(['team_id' => $support->id, 'user_id' => $fanja->id]);
});

it('rechecks the perimeter and the rights on the locked ticket (E05-REQ-11)', function (string $link, string $exception) {
    $data = assignmentTickets();
    $sophie = $data['users']['supervisor'];
    $stale = Ticket::query()->findOrFail($data['tickets']['T']->id);
    DB::table('tickets')->where('id', $stale->id)->update([
        'team_id' => $data['teams']['Logistique']->id,
        'assigned_user_id' => $link === 'assignee' ? $sophie->id : $data['users']['lova']->id,
        'created_by' => $link === 'requester' ? $sophie->id : $data['users']['admin']->id,
    ]);

    expect(fn () => app(AssignmentService::class)->reassignTicket($sophie, $stale, $data['teams']['Support'], null))
        ->toThrow($exception);

    expect($stale->fresh()->team_id)->toBe($data['teams']['Logistique']->id)
        ->and(ticketAssignmentLines($stale))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'left the perimeter' => ['none', ModelNotFoundException::class],
    'visible as requester only' => ['requester', AuthorizationException::class],
    'visible as assignee only' => ['assignee', AuthorizationException::class],
]);

it('keeps a status change and a reassignment made with stale models (E05-REQ-11)', function (bool $statusFirst) {
    $data = assignmentTickets();
    ['lina' => $lina, 'fanja' => $fanja] = $data['users'];
    $support = $data['teams']['Support'];
    $id = $data['tickets']['T']->id;
    $forStatus = Ticket::query()->findOrFail($id);
    $forAssignment = Ticket::query()->findOrFail($id);
    $status = fn () => app(ChangeTicketStatus::class)->handle($lina, $forStatus, TicketStatus::Pending);
    $assignment = fn () => app(AssignmentService::class)->reassignTicket($lina, $forAssignment, $support, $fanja->id);

    foreach ($statusFirst ? [$status, $assignment] : [$assignment, $status] as $write) {
        expect($write())->toBeTrue();
    }

    $fresh = Ticket::query()->findOrFail($id);
    expect($fresh->status)->toBe(TicketStatus::Pending)
        ->and($fresh->assigned_user_id)->toBe($fanja->id);
})->with(['status first' => true, 'assignment first' => false]);

it('keeps one open line per ticket in the database (E05-REQ-11)', function () {
    $data = assignmentTickets();

    try {
        TicketAssignment::query()->create([
            'ticket_id' => $data['tickets']['T']->id,
            'team_id' => $data['teams']['Support']->id,
            'user_id' => null,
            'assigned_by' => $data['users']['lina']->id,
            'assigned_at' => now(),
        ]);
        $this->fail('A second open line was accepted.');
    } catch (QueryException $exception) {
        expect($exception->getCode())->toBe('23505');
    }
});

it('rolls everything back together and dispatches nothing (E05-REQ-11, AD-12)', function () {
    Event::fake([TicketAssigned::class]);
    $data = assignmentTickets();
    ['lina' => $lina, 'lova' => $lova] = $data['users'];
    $ticket = $data['tickets']['T'];
    $logistique = $data['teams']['Logistique'];

    DB::beginTransaction();
    app(AssignmentService::class)->reassignTicket($lina, $ticket, $logistique, $lova->id);
    DB::rollBack();

    expectTUntouched($data);
    Event::assertNotDispatched(TicketAssigned::class);

    $this->mock(ActivityLogger::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('log unavailable'));

    expect(fn () => app(AssignmentService::class)->reassignTicket($lina, $ticket, $logistique, $lova->id))
        ->toThrow(RuntimeException::class, 'log unavailable');

    expectTUntouched($data);
    Event::assertNotDispatched(TicketAssigned::class);
});

it('reassigns, keeps the history, lets an intervener take but not reassign, and hides the ticket from the former assignee (story verify)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'lina' => $lina, 'agent' => $hery, 'fanja' => $fanja, 'lova' => $lova, 'intervenant' => $ivan] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    ['T' => $ticket, 'F' => $free] = $data['tickets'];
    $this->travelTo('2026-12-25 09:00:00 UTC');

    $this->actingAs($sophie);
    putTicketAssignment($ticket, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertSessionHasNoErrors();

    $entry = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.history.0');
    expect($entry)->toMatchArray([
        'author' => 'Sophie Superviseur',
        'sentence' => 'a réaffecté le ticket de Support · Hery R. à Support · Fanja',
        'at' => '2026-12-25T09:00:00Z',
    ])->and(ticketAssignmentLines($ticket)->pluck('user_id')->all())->toBe([$hery->id, $fanja->id]);

    $this->actingAs($ivan);
    takeTicket($free)->assertSessionHasNoErrors();
    expect($free->fresh()->assigned_user_id)->toBe($ivan->id);
    putTicketAssignment($free, ['team_id' => $support->id, 'assigned_user_id' => $hery->id])->assertForbidden();

    $this->actingAs($lina);
    putTicketAssignment($ticket, ['team_id' => $support->id, 'assigned_user_id' => $lova->id])
        ->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);
    putTicketAssignment($ticket, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])->assertSessionHasNoErrors();

    $this->actingAs($fanja);
    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
});
