<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * « M'affecter » un ticket (F11, R16, R17, Q61 §3, Q71 §4).
 */

it('takes a free ticket of one\'s team and keeps the team (E05-REQ-08)', function (string $who) {
    Event::fake([TicketAssigned::class]);
    $data = assignmentTickets();
    $user = $data['users'][$who];
    $support = $data['teams']['Support'];
    $ticket = $data['tickets']['F'];
    $this->actingAs($user);

    expect(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.can.selfAssign'))->toBeTrue();

    takeTicket($ticket)
        ->assertRedirect(route('tickets.show', $ticket))
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'success',
            'message' => Str::finish("Ticket {$ticket->ticket_number} affecté à {$user->name}", '.'),
        ]);

    [$old, $new] = ticketAssignmentLines($ticket)->all();
    expect($ticket->fresh()->assigned_user_id)->toBe($user->id)
        ->and($ticket->fresh()->team_id)->toBe($support->id)
        ->and($old->unassigned_at?->equalTo($new->assigned_at))->toBeTrue()
        ->and([$new->team_id, $new->user_id, $new->assigned_by, $new->unassigned_at])->toBe([$support->id, $user->id, $user->id, null])
        ->and(ActivityLog::query()->sole()->details)->toEqual([
            'team_id' => $support->id,
            'user_id' => $user->id,
            'from' => ['team_id' => $support->id, 'user_id' => null],
        ])
        ->and(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.can.selfAssign'))->toBeFalse();

    Event::assertDispatchedTimes(TicketAssigned::class, 1);
})->with(['agent', 'intervenant', 'supervisor']);

it('refuses the second taker with the name of the first (E05-REQ-08)', function () {
    $data = assignmentTickets();
    $ticket = $data['tickets']['F'];
    $this->actingAs($data['users']['agent']);
    takeTicket($ticket)->assertSessionHasNoErrors();

    $this->actingAs($data['users']['intervenant']);
    takeTicket($ticket)->assertRedirect()->assertSessionHasErrors(['assignment' => 'Ce ticket est déjà affecté à Hery R.']);

    expect(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.ticket.assignee.name'))->toBe('Hery R.')
        ->and(ticketAssignmentLines($ticket))->toHaveCount(2)
        ->and(ActivityLog::query()->count())->toBe(1);
});

it('requires to be a member of the ticket team, global access included (E05-REQ-08)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'admin' => $admin] = $data['users'];
    ['F' => $free, 'D' => $requested] = $data['tickets'];

    foreach ([[$sophie, $requested], [$admin, $free]] as [$user, $ticket]) {
        $this->actingAs($user);

        expect(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.can.selfAssign'))->toBeFalse();
        takeTicket($ticket)->assertForbidden();
        expect($ticket->fresh()->assigned_user_id)->toBeNull();
    }

    expect(ActivityLog::query()->count())->toBe(0);

    $data['teams']['Support']->members()->attach($admin->id);
    $this->actingAs($admin);
    takeTicket($free)->assertRedirect()->assertSessionHasNoErrors();

    expect($free->fresh()->assigned_user_id)->toBe($admin->id);
});

it('follows the role matrix on a free ticket (E05-REQ-10)', function (string $who, int $status) {
    $data = assignmentTickets();
    $ticket = $data['tickets']['F'];
    $this->actingAs($data['users'][$who]);

    takeTicket($ticket)->assertStatus($status);

    expect(ticketAssignmentLines($ticket))->toHaveCount($status === 302 ? 2 : 1)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 1 : 0)
        ->and($ticket->fresh()->assigned_user_id)->toBe($status === 302 ? $data['users'][$who]->id : null);
})->with([
    // L'administrateur n'est membre d'aucune équipe.
    'admin' => ['admin', 403],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'intervenant' => ['intervenant', 302],
    'observer' => ['observer', 403],
]);

it('never changes a ticket that already has an assignee (E05-REQ-10)', function (string $who, int $status, bool $refused) {
    $data = assignmentTickets();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users'][$who]);

    $response = takeTicket($ticket)->assertStatus($status);

    if ($refused) {
        $response->assertSessionHasErrors(['assignment' => 'Ce ticket est déjà affecté à Hery R.']);
    }

    expect($ticket->fresh()->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and(ticketAssignmentLines($ticket))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'admin' => ['admin', 403, false],
    'supervisor' => ['supervisor', 302, true],
    'agent, already theirs' => ['agent', 302, false],
    'intervenant' => ['intervenant', 302, true],
    'observer' => ['observer', 403, false],
]);

it('reads the assignee on the locked ticket (E05-REQ-11)', function () {
    $data = assignmentTickets();
    ['lina' => $lina, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    $stale = Ticket::query()->findOrFail($data['tickets']['F']->id);
    $service = app(AssignmentService::class);
    $service->reassignTicket($lina, $data['tickets']['F'], $data['teams']['Support'], $fanja->id);

    try {
        $service->selfAssignTicket($hery, $stale);
        $this->fail('A taken ticket was taken again.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['assignment'])->toBe(['Ce ticket est déjà affecté à Fanja.']);
    }

    expect($stale->fresh()->assigned_user_id)->toBe($fanja->id)
        ->and(ticketAssignmentLines($stale))->toHaveCount(2);
});

it('rechecks the perimeter and the membership on the locked ticket (E05-REQ-11)', function (bool $requester, string $exception) {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    $logistique = $data['teams']['Logistique'];
    $stale = Ticket::query()->findOrFail($data['tickets']['F']->id);
    DB::table('tickets')->where('id', $stale->id)->update([
        'team_id' => $logistique->id,
        'created_by' => $requester ? $hery->id : $data['users']['admin']->id,
    ]);

    expect(fn () => app(AssignmentService::class)->selfAssignTicket($hery, $stale))->toThrow($exception);

    expect($stale->fresh()->team_id)->toBe($logistique->id)
        ->and($stale->fresh()->assigned_user_id)->toBeNull()
        ->and(ticketAssignmentLines($stale))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'left the perimeter' => [false, ModelNotFoundException::class],
    'visible as requester only' => [true, AuthorizationException::class],
]);
