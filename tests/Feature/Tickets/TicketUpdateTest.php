<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Events\TicketUpdated;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\CustomerFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;

beforeEach(fn () => resetTicketNumbers());

it('edits the five fields, empties the due date and writes no team, assignee or assignment (E04-REQ-43)', function () {
    $data = ticketPerimeter();
    $customerA = CustomerFactory::new()->create(['name' => 'Boutique A']);
    $customerB = CustomerFactory::new()->create(['name' => 'Boutique B']);
    $ticket = createEditableTicket($data, ['customer' => $customerA]);
    $this->actingAs($data['users']['agent']);
    $assignments = TicketAssignment::query()->count();

    $this->put(route('tickets.update', $ticket), editPayload([
        'title' => 'Nouveau titre',
        'description' => 'Précisions',
        'priority' => 'high',
        'due_at' => '',
        'customer_id' => $customerB->id,
    ]))->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ticket enregistré.']);

    $fresh = $ticket->fresh();
    expect($fresh->title)->toBe('Nouveau titre')
        ->and($fresh->description)->toBe('Précisions')
        ->and($fresh->priority)->toBe(TicketPriority::High)
        ->and($fresh->due_at)->toBeNull()
        ->and($fresh->customer_id)->toBe($customerB->id)
        ->and($fresh->team_id)->toBe($data['teams']['Support']->id)
        ->and($fresh->assigned_user_id)->toBeNull()
        ->and(TicketAssignment::query()->count())->toBe($assignments);
});

it('refuses invalid values with the creation messages and writes nothing (E04-REQ-43)', function (array $override, string $field, string $message) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $before = $ticket->fresh();
    $logs = ActivityLog::query()->count();

    $payload = editPayload($override);
    if ($field === 'title' && ! array_key_exists('title', $override)) {
        unset($payload['title']);
    }

    $this->from(route('tickets.show', $ticket))->put(route('tickets.update', $ticket), $payload)
        ->assertRedirect(route('tickets.show', $ticket))
        ->assertSessionHasErrors([$field => $message]);

    expect($ticket->fresh()->updated_at->equalTo($before->updated_at))->toBeTrue()
        ->and($ticket->fresh()->title)->toBe('Compte pub suspendu')
        ->and(ActivityLog::query()->count())->toBe($logs);
})->with([
    'title too long' => [['title' => str_repeat('a', 201)], 'title', 'Le titre ne doit pas dépasser 200 caractères.'],
    'priority missing' => [['priority' => null], 'priority', 'Choisissez une priorité de la liste.'],
    'description too long' => [['description' => str_repeat('a', 10001)], 'description', 'La description ne doit pas dépasser 10 000 caractères.'],
    'title missing' => [[], 'title', 'Saisissez un titre.'],
    'unknown priority' => [['priority' => 'bloque'], 'priority', 'Choisissez une priorité de la liste.'],
    'impossible date' => [['due_at' => '2026-02-30'], 'due_at', 'Saisissez une date valide.'],
    'unknown customer' => [['customer_id' => 999999], 'customer_id', 'Choisissez un client de la liste.'],
]);

it('lets only the roles with the update permission edit a ticket (E04-REQ-44)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users'][$role]);

    $this->put(route('tickets.update', $ticket), editPayload(['title' => 'Autre titre']))->assertStatus($status);

    expect($ticket->fresh()->title)->toBe($status === 302 ? 'Autre titre' : 'Compte pub suspendu');
})->with('ticket update roles');

it('answers 404 outside the perimeter and for an unknown ticket, and 302 to the requester (E04-REQ-44)', function () {
    $data = ticketPerimeter();
    $logistics = createEditableTicket($data, ['by' => $data['users']['admin'], 'team' => $data['teams']['Logistique']]);
    $requested = createEditableTicket($data, ['by' => $data['users']['mamy'], 'team' => $data['teams']['Support']]);

    $this->actingAs($data['users']['agent']);
    $this->put(route('tickets.update', $logistics), editPayload(['title' => 'Piraté']))->assertNotFound();
    $this->put(route('tickets.update', 999999), editPayload())->assertNotFound();

    // Le demandeur garde la main sur son ticket, hors de ses équipes (périmètre « demandeur »).
    $this->actingAs($data['users']['mamy']);
    $this->put(route('tickets.update', $requested), editPayload(['title' => 'Mon ticket']))->assertRedirect();

    expect($logistics->fresh()->title)->toBe('Compte pub suspendu')
        ->and($requested->fresh()->title)->toBe('Mon ticket');
});

it('writes nothing, no history and no event when the form is identical (E04-REQ-48)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data, ['description' => 'Texte']);
    $this->actingAs($data['users']['agent']);
    $this->travelTo(now()->addHour());
    $logs = ActivityLog::query()->count();
    $updatedAt = $ticket->fresh()->updated_at;
    Event::fake([TicketUpdated::class]);

    $this->put(route('tickets.update', $ticket), editPayload(['description' => 'Texte']))
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.toast');

    expect($ticket->fresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(ActivityLog::query()->count())->toBe($logs);
    Event::assertNotDispatched(TicketUpdated::class);
});

it('treats an empty description as an unchanged null description (E04-REQ-48)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    Event::fake([TicketUpdated::class]);

    $this->put(route('tickets.update', $ticket), editPayload(['description' => '   ']))->assertRedirect();

    expect(ActivityLog::query()->where('action', 'ticket.updated')->count())->toBe(0);
    Event::assertNotDispatched(TicketUpdated::class);
});

it('writes one ticket.updated with the field names and the from/to values, never the texts, and dispatches TicketUpdated once (E04-REQ-50)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    Event::fake([TicketUpdated::class]);

    $this->put(route('tickets.update', $ticket), editPayload([
        'title' => 'Titre très confidentiel',
        'description' => 'Description très confidentielle',
        'priority' => 'high',
    ]))->assertRedirect();

    $log = ActivityLog::query()->where('action', 'ticket.updated')->sole();
    expect($log->details)->toEqual(['fields' => ['title', 'description', 'priority'], 'priority' => ['from' => 'normal', 'to' => 'high']])
        ->and($log->user_id)->toBe($agent->id)
        ->and($log->subject_type)->toBe('ticket')
        ->and($log->subject_id)->toBe($ticket->id)
        ->and(json_encode($log->details, JSON_THROW_ON_ERROR))->not->toContain('confidentiel');
    Event::assertDispatchedTimes(TicketUpdated::class, 1);
    Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $event): bool => $event->ticketId === $ticket->id
        && $event->fields === ['title', 'description', 'priority']);
});

it('records the cleared due date and the new customer as from/to values (E04-REQ-50)', function () {
    $data = ticketPerimeter();
    $customer = CustomerFactory::new()->create();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    $this->put(route('tickets.update', $ticket), editPayload(['due_at' => '', 'customer_id' => $customer->id]))->assertRedirect();

    expect(ActivityLog::query()->where('action', 'ticket.updated')->sole()->details)->toEqual([
        'fields' => ['due_at', 'customer_id'],
        'due_at' => ['from' => '2026-12-20', 'to' => null],
        'customer_id' => ['from' => null, 'to' => $customer->id],
    ]);
});

it('rolls back the edit and sends no event when the history cannot be written (E04-REQ-50)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    Event::fake([TicketUpdated::class]);
    $this->partialMock(ActivityLogger::class, function (MockInterface $mock): void {
        $mock->shouldReceive('record')
            ->with(Mockery::any(), ActivityAction::TicketUpdated, Mockery::any(), Mockery::any())
            ->andThrow(new RuntimeException('history down'));
        $mock->shouldReceive('record')->passthru();
    });

    $this->put(route('tickets.update', $ticket), editPayload(['title' => 'Annulé']))->assertStatus(500);

    expect($ticket->fresh()->title)->toBe('Compte pub suspendu');
    Event::assertNotDispatched(TicketUpdated::class);
});

it('keeps the status, dates, team and assignee of a ticket it edits', function () {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($data['users']['agent'])
        ->createdBy($data['users']['agent'])->create(['status' => 'resolved', 'resolved_at' => '2026-12-01 10:00:00', 'priority' => 'normal']);
    $this->actingAs($data['users']['agent']);

    $this->put(route('tickets.update', $ticket), editPayload(['title' => 'Autre', 'due_at' => '', 'priority' => 'low', 'status' => 'closed', 'team_id' => $data['teams']['Direction']->id]))->assertRedirect();

    $fresh = Ticket::query()->findOrFail($ticket->id);
    expect($fresh->status->value)->toBe('resolved')
        ->and($fresh->team_id)->toBe($data['teams']['Support']->id)
        ->and($fresh->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and($fresh->closed_at)->toBeNull();
});
