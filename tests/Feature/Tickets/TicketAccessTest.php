<?php

use App\Domain\Tickets\Models\Ticket;
use Database\Factories\TicketFactory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => resetTicketNumbers());

it('answers 403 to a role without tickets.create and writes nothing, not even a number (E04-REQ-21)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $this->actingAs($data['users'][$role]);

    $this->post(route('tickets.store'), ['title' => 'Test', 'team_id' => $data['teams']['Support']->id]);

    $created = Ticket::query()->count();
    expect($created)->toBe($status === 302 ? 1 : 0);

    if ($status === 403) {
        $this->post(route('tickets.store'), ['title' => 'Test', 'team_id' => $data['teams']['Support']->id])->assertForbidden();
        // La validation n'a pas tourné non plus : une saisie invalide reste un 403.
        $this->post(route('tickets.store'), [])->assertForbidden();
    }

    $this->actingAs($data['users']['supervisor']);
    $this->post(route('tickets.store'), ['title' => 'Suivant', 'team_id' => $data['teams']['Support']->id]);
    expect(Ticket::query()->orderByDesc('id')->first()?->ticket_number)->toBe($status === 302 ? 'SAV-000002' : 'SAV-000001');
})->with('ticket create roles');

it('tells the page whether the user can create a ticket (E04-REQ-21)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $this->actingAs($data['users'][$role]);

    $this->get(route('tickets.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tickets/Index')
            ->where('can.create', $status === 302)
            ->when($status === 403, fn (Assert $page) => $page->where('teamOptions', [])));
})->with('ticket create roles');

it('answers 404 for a ticket out of the perimeter or unknown (E04-REQ-23)', function () {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Logistique'])->createdBy($data['users']['admin'])->create();

    $this->actingAs($data['users']['admin']);
    inertiaGet(route('tickets.show', $ticket))->assertOk();

    $this->actingAs($data['users']['agent']);
    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
    inertiaGet('/tickets/999999')->assertNotFound();
});

it('answers 404 to the observer and the intervenant outside their perimeter, never 403 (E04-REQ-23)', function (string $role) {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Logistique'])->createdBy($data['users']['admin'])->create();

    $this->actingAs($data['users'][$role]);
    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
})->with(['observer', 'intervenant']);

it('shows a ticket to its team, its assignee and its requester', function () {
    $data = ticketPerimeter();
    $logistique = $data['teams']['Logistique'];
    $assigned = TicketFactory::new()->inTeam($logistique)->assignedTo($data['users']['agent'])->createdBy($data['users']['admin'])->create();
    $requested = TicketFactory::new()->inTeam($logistique)->createdBy($data['users']['agent'])->create();
    $own = TicketFactory::new()->inTeam($data['teams']['Support'])->createdBy($data['users']['admin'])->create();

    $this->actingAs($data['users']['agent']);

    inertiaGet(route('tickets.show', $assigned))->assertOk();
    inertiaGet(route('tickets.show', $requested))->assertOk();
    inertiaGet(route('tickets.show', $own))->assertOk();
});

it('shares the tickets permission with the five roles for the navigation entry (E04-REQ-24)', function (string $role) {
    $data = ticketPerimeter();
    $this->actingAs($data['users'][$role]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.permissions', fn ($permissions) => in_array('tickets.view', $permissions->all(), true)));
})->with(['admin', 'supervisor', 'agent', 'observer', 'intervenant']);

it('redirects a guest to the login page', function () {
    $this->get(route('tickets.index'))->assertRedirect(route('login'));
});
