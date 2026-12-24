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
    $this->travelTo('2026-12-11 08:00:00 UTC');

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
        'overdue' => false,
        'description' => 'Détail',
        'customer' => ['id' => $customer->id, 'name' => 'Boutique Analakely'],
        'requester' => ['id' => $data['users']['supervisor']->id, 'name' => 'Sophie Superviseur'],
        'createdAt' => '2026-12-10T07:30:00Z',
        'hasConversation' => false,
        'conversationId' => null,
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

it('lists the linked messages oldest first, without the notes, and links back to the conversation (E04-REQ-41)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->forConversation($g)->create();
    // Même une note liée par un jeu de données ne s'affiche jamais.
    DB::table('ticket_messages')->insert(collect(['m3', 'm1', 'n1', 'm2'])->map(fn (string $key): array => ['ticket_id' => $ticket->id, 'message_id' => $m[$key]->id])->all());

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect(array_column($props['linkedMessages'], 'id'))->toBe([$m['m1']->id, $m['m2']->id, $m['m3']->id])
        ->and($props['linkedMessages'][0])->toMatchArray(['author' => 'Lova', 'content' => 'Mon compte pub est suspendu', 'attachments' => []])
        ->and($props['linkedMessages'][0]['sentAt'])->toBe('2026-12-18T08:01:00Z')
        ->and($props['ticket']['conversationId'])->toBe($g->id)
        ->and(json_encode($props, JSON_THROW_ON_ERROR))->not->toContain('Note interne');
});

it('shows the linked messages, without the conversation link, to a user who does not see the conversation (E04-REQ-63)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['admin']);
    $ticket = TicketFactory::new()->inTeam($data['teams']['Direction'])->createdBy($data['users']['admin'])->forConversation($g)->create();
    DB::table('ticket_messages')->insert(['ticket_id' => $ticket->id, 'message_id' => $data['messages']['m1']->id]);

    $this->actingAs($data['users']['mamy']);
    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect(array_column($props['linkedMessages'], 'id'))->toBe([$data['messages']['m1']->id])
        ->and($props['ticket']['conversationId'])->toBeNull()
        ->and($props['ticket']['hasConversation'])->toBeTrue();
});

it('gives a ticket without conversation no linked message and no conversation id', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['agent']);
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->create();

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect($props['linkedMessages'])->toBe([])
        ->and($props['ticket']['conversationId'])->toBeNull();
});

it('sends the edit and comment rights from the policy, by permission and perimeter (E04-REQ-44, E04-REQ-55)', function (string $role, bool $update, bool $changeStatus, bool $comment, bool $assign, bool $selfAssign) {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->create();
    $this->actingAs($data['users'][$role]);

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect($props['can'])->toBe(['update' => $update, 'changeStatus' => $changeStatus, 'comment' => $comment, 'assign' => $assign, 'selfAssign' => $selfAssign])
        ->and(array_keys($props))->toContain('comments', 'history', 'linkedMessages', 'ticket');
})->with([
    'admin' => ['admin', true, true, true, true, false],
    'supervisor' => ['supervisor', true, true, true, true, true],
    'agent' => ['agent', true, true, true, false, true],
    'intervenant' => ['intervenant', false, true, true, false, true],
    'observer' => ['observer', false, false, false, false, false],
]);

it('proposes customers to the edit dialog only to who can edit, on demand (E04-REQ-43)', function () {
    $data = ticketPerimeter();
    CustomerFactory::new()->create(['name' => 'Boutique Analakely']);
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->create();

    $this->actingAs($data['users']['agent']);
    $withOptions = test()->get(route('tickets.show', $ticket).'?recherche_client=Analakely', [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'tickets/Show', 'X-Inertia-Partial-Data' => 'customerOptions'])->json('props.customerOptions');

    $this->actingAs($data['users']['observer']);
    $withoutRight = test()->get(route('tickets.show', $ticket).'?recherche_client=Analakely', [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'tickets/Show', 'X-Inertia-Partial-Data' => 'customerOptions'])->json('props.customerOptions');

    expect(array_column($withOptions, 'name'))->toBe(['Boutique Analakely'])
        ->and($withoutRight)->toBe([]);
});
