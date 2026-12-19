<?php

use Database\Factories\CustomerFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => resetTicketNumbers());

it('gives the detail of a ticket without conversation (E04-REQ-22)', function () {
    $data = ticketPerimeter();
    $customer = CustomerFactory::new()->create(['name' => 'Boutique Analakely']);
    $ticket = TicketFactory::new()
        ->inTeam($data['teams']['Support'])
        ->assignedTo($data['users']['agent'])
        ->createdBy($data['users']['supervisor'])
        ->forCustomer($customer)
        ->createdAt(Carbon::parse('2026-12-10 07:30:00', 'UTC'))
        ->create(['title' => 'Livrer 5 comptes pub', 'description' => 'Détail', 'due_at' => '2026-12-12', 'ticket_number' => 'SAV-000007']);
    $this->actingAs($data['users']['agent']);

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->assertJsonPath('component', 'tickets/Show')->json('props.ticket');

    expect($props)->toBe([
        'id' => $ticket->id,
        'number' => 'SAV-000007',
        'title' => 'Livrer 5 comptes pub',
        'status' => 'new',
        'priority' => 'normal',
        'dueAt' => '2026-12-12',
        'team' => ['id' => $data['teams']['Support']->id, 'name' => 'Support'],
        'assignee' => ['id' => $data['users']['agent']->id, 'name' => 'Hery R.'],
        'description' => 'Détail',
        'customer' => ['id' => $customer->id, 'name' => 'Boutique Analakely'],
        'requester' => ['id' => $data['users']['supervisor']->id, 'name' => 'Sophie Superviseur'],
        'createdAt' => '2026-12-10T07:30:00Z',
        'hasConversation' => false,
    ]);
});

it('sends empty fields as null, and the due date never shifted by a timezone', function () {
    $data = ticketPerimeter();
    config(['sav.display_timezone' => 'Pacific/Auckland']);
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->createdBy($data['users']['supervisor'])->create(['due_at' => '2026-12-12']);
    $this->actingAs($data['users']['supervisor']);

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.ticket');

    expect($props['assignee'])->toBeNull()
        ->and($props['customer'])->toBeNull()
        ->and($props['description'])->toBeNull()
        ->and($props['dueAt'])->toBe('2026-12-12');
});

it('stores the due date as a plain date and the instants with a timezone (INV-5)', function () {
    $columns = collect(DB::select("select column_name, data_type from information_schema.columns where table_name = 'tickets'"))
        ->pluck('data_type', 'column_name');

    expect($columns['due_at'])->toBe('date')
        ->and($columns['created_at'])->toBe('timestamp with time zone')
        ->and($columns['resolved_at'])->toBe('timestamp with time zone')
        ->and($columns['closed_at'])->toBe('timestamp with time zone');
});
