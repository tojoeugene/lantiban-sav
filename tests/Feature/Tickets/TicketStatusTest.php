<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;

beforeEach(fn () => resetTicketNumbers());

it('lets an intervenant move a ticket through the statuses with a confirmation (E04-REQ-45, E04-REQ-46)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['intervenant']);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'pending'])->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Statut mis à jour.']);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Pending);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'resolved'])->assertRedirect();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved);
});

it('refuses an unknown or missing status and writes nothing (E04-REQ-45)', function (array $payload) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    $this->from(route('tickets.show', $ticket))->put(route('tickets.status.update', $ticket), $payload)
        ->assertRedirect(route('tickets.show', $ticket))
        ->assertSessionHasErrors(['status' => 'Choisissez un statut de la liste.']);

    expect($ticket->fresh()->status)->toBe(TicketStatus::New)
        ->and(ActivityLog::query()->where('action', 'ticket.status_changed')->count())->toBe(0);
})->with([
    'unknown' => [['status' => 'bloque']],
    'missing' => [[]],
]);

it('lets only the roles with the change-status permission move a ticket (E04-REQ-46)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users'][$role]);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])->assertStatus($status);

    expect($ticket->fresh()->status)->toBe($status === 302 ? TicketStatus::Open : TicketStatus::New);
})->with('ticket status roles');

it('answers 404 outside the perimeter and for an unknown ticket (E04-REQ-46)', function () {
    $data = ticketPerimeter();
    $logistics = createEditableTicket($data, ['by' => $data['users']['admin'], 'team' => $data['teams']['Logistique']]);
    $this->actingAs($data['users']['agent']);

    $this->put(route('tickets.status.update', $logistics), ['status' => 'open'])->assertNotFound();
    $this->put(route('tickets.status.update', 999999), ['status' => 'open'])->assertNotFound();

    expect($logistics->fresh()->status)->toBe(TicketStatus::New);
});

it('sets and clears the resolution and closing dates by status (E04-REQ-47)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $change = fn (string $status) => $this->put(route('tickets.status.update', $ticket), ['status' => $status])->assertRedirect();
    $dates = fn (): array => [
        $ticket->fresh()->resolved_at?->toIso8601ZuluString(),
        $ticket->fresh()->closed_at?->toIso8601ZuluString(),
    ];

    $this->travelTo('2026-12-20 10:00:00');
    $change('resolved');
    expect($dates())->toBe(['2026-12-20T10:00:00Z', null]);

    $this->travelTo('2026-12-21 11:00:00');
    $change('closed');
    expect($dates())->toBe(['2026-12-20T10:00:00Z', '2026-12-21T11:00:00Z']);

    $change('open');
    expect($dates())->toBe([null, null]);

    // Fermé qui repasse « Résolu » : nouvelle date de résolution, date de fermeture effacée (Q57 §3).
    $change('closed');
    $this->travelTo('2026-12-22 12:00:00');
    $change('resolved');
    expect($dates())->toBe(['2026-12-22T12:00:00Z', null]);

    // Jamais résolu : seule la date de fermeture.
    $change('new');
    $change('closed');
    expect($dates()[0])->toBeNull()
        ->and($dates()[1])->toBe('2026-12-22T12:00:00Z');
});

it('does nothing when the status is already the requested one (E04-REQ-48)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data, ['status' => TicketStatus::Open]);
    $this->actingAs($data['users']['agent']);
    $this->travelTo(now()->addHour());
    $updatedAt = $ticket->fresh()->updated_at;
    $logs = ActivityLog::query()->count();
    Event::fake([TicketStatusChanged::class]);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.toast');

    expect($ticket->fresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(ActivityLog::query()->count())->toBe($logs);
    Event::assertNotDispatched(TicketStatusChanged::class);
});

it('writes ticket.status_changed with from and to and dispatches TicketStatusChanged once (E04-REQ-50)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    Event::fake([TicketStatusChanged::class]);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])->assertRedirect();

    $log = ActivityLog::query()->where('action', 'ticket.status_changed')->sole();
    expect($log->details)->toEqual(['from' => 'new', 'to' => 'open'])
        ->and($log->user_id)->toBe($agent->id)
        ->and($log->subject_id)->toBe($ticket->id);
    Event::assertDispatchedTimes(TicketStatusChanged::class, 1);
    Event::assertDispatched(TicketStatusChanged::class, fn (TicketStatusChanged $event): bool => $event->ticketId === $ticket->id
        && $event->from === 'new' && $event->to === 'open' && $event->byUserId === $data['users']['agent']->id);
});

it('rolls back the status and its dates and sends no event when the history cannot be written (E04-REQ-50)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    Event::fake([TicketStatusChanged::class]);
    $this->partialMock(ActivityLogger::class, function (MockInterface $mock): void {
        $mock->shouldReceive('record')
            ->with(Mockery::any(), ActivityAction::TicketStatusChanged, Mockery::any(), Mockery::any())
            ->andThrow(new RuntimeException('history down'));
        $mock->shouldReceive('record')->passthru();
    });

    $this->put(route('tickets.status.update', $ticket), ['status' => 'resolved'])->assertStatus(500);

    $fresh = Ticket::query()->findOrFail($ticket->id);
    expect($fresh->status)->toBe(TicketStatus::New)
        ->and($fresh->resolved_at)->toBeNull();
    Event::assertNotDispatched(TicketStatusChanged::class);
});

it('never touches the team or the assignee when the status changes', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'closed'])->assertRedirect();

    expect($ticket->fresh()->team_id)->toBe($data['teams']['Support']->id)
        ->and($ticket->fresh()->assigned_user_id)->toBeNull();
});
