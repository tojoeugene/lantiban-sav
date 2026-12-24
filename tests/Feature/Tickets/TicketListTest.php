<?php

use Database\Factories\CustomerFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => resetTicketNumbers());

it('lists 50 visible tickets per page, newest first, and none out of the perimeter (E04-REQ-24)', function () {
    $data = ticketPerimeter();
    $support = $data['teams']['Support'];
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');

    $visible = [];
    for ($i = 0; $i < 55; $i++) {
        $visible[] = TicketFactory::new()->inTeam($support)->createdBy($data['users']['admin'])->createdAt($base->copy()->addMinutes($i))->create();
    }
    $hidden = TicketFactory::new()->count(3)->inTeam($data['teams']['Logistique'])->createdBy($data['users']['admin'])->createdAt($base->copy()->addDay())->create();

    $this->actingAs($data['users']['agent']);

    $first = inertiaGet(route('tickets.index', ['vue' => 'mon-equipe']))->assertOk()->json('props.tickets');
    $second = inertiaGet(route('tickets.index', ['vue' => 'mon-equipe', 'page' => 2]))->assertOk()->json('props.tickets');

    $expected = array_reverse(array_column($visible, 'id'));
    expect(array_column($first['data'], 'id'))->toBe(array_slice($expected, 0, 50))
        ->and(array_column($second['data'], 'id'))->toBe(array_slice($expected, 50))
        ->and($first['pagination'])->toMatchArray(['currentPage' => 1, 'lastPage' => 2, 'total' => 55])
        ->and(array_intersect(array_column($first['data'], 'id'), $hidden->pluck('id')->all()))->toBe([]);
});

it('breaks a creation date tie by the identifier', function () {
    $data = ticketPerimeter();
    $at = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $a = TicketFactory::new()->inTeam($data['teams']['Support'])->createdAt($at)->create();
    $b = TicketFactory::new()->inTeam($data['teams']['Support'])->createdAt($at)->create();

    $this->actingAs($data['users']['agent']);

    expect(inertiaGet(route('tickets.index', ['vue' => 'mon-equipe']))->json('props.tickets.data.*.id'))->toBe([$b->id, $a->id]);
});

it('redirects a page past the last one to the last page', function () {
    $data = ticketPerimeter();
    TicketFactory::new()->count(55)->inTeam($data['teams']['Support'])->create();
    $this->actingAs($data['users']['agent']);

    $this->get(route('tickets.index', ['vue' => 'mon-equipe', 'page' => 9]))->assertRedirect(route('tickets.index').'?vue=mon-equipe&page=2');
});

it('answers an empty list with no ticket', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->get(route('tickets.index', ['vue' => 'mon-equipe']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tickets.data', [])
        ->where('tickets.pagination.total', 0));
});

it('gives every row the fields of the list', function () {
    // Avant l'échéance : « en retard » ne dépend pas du jour où tourne le test.
    $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'UTC'));
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($data['users']['agent'])->create(['due_at' => '2026-12-12']);
    $other = TicketFactory::new()->inTeam($data['teams']['Support'])->create();
    $this->actingAs($data['users']['agent']);

    $rows = inertiaGet(route('tickets.index', ['vue' => 'mon-equipe']))->json('props.tickets.data');
    $row = collect($rows)->firstWhere('id', $ticket->id);

    expect($row)->toBe([
        'id' => $ticket->id,
        'number' => $ticket->ticket_number,
        'title' => $ticket->title,
        'status' => 'new',
        'priority' => 'normal',
        'dueAt' => '2026-12-12',
        'team' => ['id' => $data['teams']['Support']->id, 'name' => 'Support'],
        'assignee' => ['id' => $data['users']['agent']->id, 'name' => 'Hery R.'],
        'customer' => null,
        'requester' => ['id' => $ticket->created_by, 'name' => $ticket->requester->name],
        'createdAt' => $ticket->created_at->toIso8601ZuluString(),
        'overdue' => false,
    ]);
    expect(collect($rows)->firstWhere('id', $other->id)['assignee'])->toBeNull();
});

it('offers every team by name with its active members, the agent teams marked mine (E04-REQ-17)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['agent']);

    $options = inertiaGet(route('tickets.index'))->json('props.teamOptions');
    $support = $data['teams']['Support'];
    $direction = $data['teams']['Direction'];

    expect(array_column($options, 'name'))->toBe(['Direction', 'Logistique', 'Support'])
        ->and(array_column($options, 'mine'))->toBe([false, false, true])
        // Membres actifs par nom, quel que soit leur rôle ; le compte désactivé est absent.
        ->and($options[0])->toBe(['id' => $direction->id, 'name' => 'Direction', 'mine' => false, 'members' => [['id' => $data['users']['mamy']->id, 'name' => 'Mamy']]])
        ->and(array_column($options[2]['members'], 'name'))->toBe(['Hery R.', 'Ivan Intervenant', 'Olivia Observatrice', 'Sophie Superviseur'])
        ->and($options[2]['id'])->toBe($support->id);
});

it('loads the customer options only on demand, 20 at most by name', function () {
    $data = ticketPerimeter();
    foreach (['Zebre', 'Alpha', 'Beta'] as $name) {
        CustomerFactory::new()->create(['name' => $name]);
    }
    $this->actingAs($data['users']['agent']);

    $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->missing('customerOptions'));

    $response = $this->get(route('tickets.index'), [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'tickets/Index', 'X-Inertia-Partial-Data' => 'customerOptions']);
    expect(array_column($response->json('props.customerOptions'), 'name'))->toBe(['Alpha', 'Beta', 'Zebre']);

    $search = $this->get(route('tickets.index', ['recherche_client' => 'be']), [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'tickets/Index', 'X-Inertia-Partial-Data' => 'customerOptions']);
    expect(array_column($search->json('props.customerOptions'), 'name'))->toBe(['Beta']);
});
