<?php

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\ConversationFactory;
use Database\Factories\CustomerFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    resetTicketNumbers();
    // « Hier » reste stable, dans le fuseau d'affichage comme en UTC (INV-5).
    $this->travelTo(Carbon::parse('2026-12-19 09:00:00', 'UTC'));
});

/**
 * `ticketPerimeter()` avec « Lina » (superviseur, Logistique) et neuf tickets,
 * créés dans l'ordre S1, S2, S3, S4, D1, D2, L1, L2, S5.
 *
 * @return array{users: array<string, User>, teams: array<string, Team>, tickets: array<string, Ticket>}
 */
function ticketListFixture(): array
{
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;

    $users['lina'] = User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Lina']);
    $teams['Logistique']->members()->attach($users['lina']);

    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $minute = 0;
    $make = function (Team $team, ?User $assignee = null, ?User $by = null, array $attributes = []) use ($base, &$minute): Ticket {
        $factory = TicketFactory::new()->inTeam($team)->createdAt($base->copy()->addMinutes($minute++));
        $factory = $assignee === null ? $factory : $factory->assignedTo($assignee);
        $factory = $by === null ? $factory : $factory->createdBy($by);

        return $factory->create($attributes);
    };
    $customer = CustomerFactory::new()->create(['name' => 'Rakoto']);
    $yesterday = '2026-12-18';
    $lastWeek = '2026-12-12';

    $tickets = [
        'S1' => $make($teams['Support'], $users['agent'], $users['admin'], ['status' => TicketStatus::Open, 'priority' => TicketPriority::High, 'due_at' => $yesterday, 'customer_id' => $customer->id]),
        'S2' => $make($teams['Support'], by: $users['supervisor']),
        'S3' => $make($teams['Support'], $users['supervisor'], attributes: ['status' => TicketStatus::Resolved, 'due_at' => $lastWeek]),
        'S4' => $make($teams['Support'], $users['agent'], attributes: ['status' => TicketStatus::Closed]),
        'D1' => $make($teams['Direction'], $users['mamy'], $users['agent'], ['status' => TicketStatus::Open]),
        'D2' => $make($teams['Direction'], by: $users['mamy']),
        'L1' => $make($teams['Logistique'], by: $users['admin'], attributes: ['priority' => TicketPriority::High, 'due_at' => $yesterday]),
        'L2' => $make($teams['Logistique'], $users['agent']),
        'S5' => $make($teams['Support'], by: $users['lina']),
    ];

    return ['users' => $users, 'teams' => $teams, 'tickets' => $tickets];
}

/**
 * Props d'une visite de la liste.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function ticketListProps(array $query = []): array
{
    return inertiaGet(route('tickets.index', $query))->assertOk()->json('props');
}

/**
 * Noms (S1, D1…) des tickets de la première page, dans l'ordre.
 *
 * @param  array{tickets: array<string, Ticket>}  $data
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function ticketListNames(array $data, array $query = []): array
{
    $names = [];
    foreach ($data['tickets'] as $name => $ticket) {
        $names[$ticket->id] = $name;
    }

    return array_map(fn (array $row): string => $names[$row['id']], ticketListProps($query)['tickets']['data']);
}

it('gives the agent each view, the default being « Mes tickets » (E04-REQ-58)', function () {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);

    expect(ticketListNames($data))->toBe(['L2', 'S4', 'S1'])
        ->and(ticketListNames($data, ['vue' => 'mes-demandes']))->toBe(['D1'])
        ->and(ticketListNames($data, ['vue' => 'mon-equipe']))->toBe(['S5', 'S4', 'S3', 'S2', 'S1'])
        ->and(ticketListNames($data, ['vue' => 'non-affectes']))->toBe(['S5', 'S2']);

    foreach (['mes-tickets', 'mes-demandes', 'mon-equipe', 'non-affectes'] as $view) {
        expect(ticketListProps(['vue' => $view])['filters']['view'])->toBe($view);
    }
});

it('gives the administrator each view, « Tous » included (E04-REQ-58)', function () {
    $data = ticketListFixture();
    $this->actingAs($data['users']['admin']);

    expect(ticketListNames($data))->toBe([])
        ->and(ticketListNames($data, ['vue' => 'mes-demandes']))->toBe(['L1', 'S1'])
        ->and(ticketListNames($data, ['vue' => 'mon-equipe']))->toBe([])
        ->and(ticketListNames($data, ['vue' => 'non-affectes']))->toBe(['S5', 'L1', 'D2', 'S2'])
        ->and(ticketListNames($data, ['vue' => 'tous']))->toBe(['S5', 'L2', 'L1', 'D2', 'D1', 'S4', 'S3', 'S2', 'S1'])
        ->and(ticketListProps()['filterOptions']['views'])->toBe(['mes-tickets', 'mes-demandes', 'mon-equipe', 'non-affectes', 'tous']);
});

it('gives the other roles their views, without « Tous » (E04-REQ-58)', function () {
    $data = ticketListFixture();
    $views = ['mes-tickets', 'mes-demandes', 'mon-equipe', 'non-affectes', 'perimetre'];

    $this->actingAs($data['users']['supervisor']);
    expect(ticketListNames($data))->toBe(['S3'])
        ->and(ticketListNames($data, ['vue' => 'mes-demandes']))->toBe(['S2'])
        ->and(ticketListProps()['filterOptions']['views'])->toBe($views);

    foreach (['intervenant', 'observer'] as $name) {
        $this->actingAs($data['users'][$name]);
        expect(ticketListNames($data))->toBe([])
            ->and(ticketListNames($data, ['vue' => 'mon-equipe']))->toBe(['S5', 'S4', 'S3', 'S2', 'S1'])
            ->and(ticketListProps()['filterOptions']['views'])->toBe($views);
    }
});

it('ignores a forbidden or unknown view (E04-REQ-60)', function (array $query) {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);

    expect(ticketListNames($data, $query))->toBe(['L2', 'S4', 'S1'])
        ->and(ticketListProps($query)['filters']['view'])->toBe('mes-tickets');
})->with([
    'forbidden' => [['vue' => 'tous']],
    'unknown' => [['vue' => 'xyz']],
    'not a string' => [['vue' => ['a']]],
]);

it('combines the view with the filters (E04-REQ-59)', function () {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);
    $query = ['vue' => 'mon-equipe', 'en_retard' => '1', 'priorite' => 'high'];

    expect(ticketListNames($data, $query))->toBe(['S1'])
        ->and(ticketListProps($query)['filters'])->toBe([
            'view' => 'mon-equipe',
            'statuses' => [],
            'priorities' => ['high'],
            'teamId' => null,
            'agentId' => null,
            'overdue' => true,
        ]);
});

it('filters several statuses and keeps the known ones (E04-REQ-59)', function () {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);

    expect(ticketListNames($data, ['vue' => 'mon-equipe', 'statut' => 'new,open']))->toBe(['S5', 'S2', 'S1'])
        ->and(ticketListNames($data, ['vue' => 'mon-equipe', 'statut' => 'new,inconnu']))->toBe(['S5', 'S2'])
        ->and(ticketListProps(['vue' => 'mon-equipe', 'statut' => 'new,inconnu'])['filters']['statuses'])->toBe(['new'])
        ->and(ticketListNames($data, ['vue' => 'mon-equipe', 'statut' => 'inconnu']))->toBe(['S5', 'S4', 'S3', 'S2', 'S1'])
        ->and(ticketListProps(['vue' => 'mon-equipe', 'statut' => 'inconnu'])['filters']['statuses'])->toBe([]);
});

it('filters several priorities and keeps the known ones (E05-REQ-55)', function (mixed $value, array $priorities, array $names) {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);
    $query = ['vue' => 'mon-equipe', 'priorite' => $value];

    expect(ticketListProps($query)['filters']['priorities'])->toBe($priorities)
        ->and(ticketListNames($data, $query))->toBe($names);
})->with([
    'two, in the enum order' => ['urgent,high', ['high', 'urgent'], ['S1']],
    'normal and high' => ['high,normal,high', ['normal', 'high'], ['S5', 'S4', 'S3', 'S2', 'S1']],
    'one, as before' => ['high', ['high'], ['S1']],
    'one known among unknown' => ['urgent,x', ['urgent'], []],
    'unknown' => ['x', [], ['S5', 'S4', 'S3', 'S2', 'S1']],
    'array' => [['high'], [], ['S5', 'S4', 'S3', 'S2', 'S1']],
]);

it('keeps several priorities in the page links (E05-REQ-55)', function () {
    $data = ticketPerimeter();
    TicketFactory::new()->count(51)->inTeam($data['teams']['Support'])->assignedTo($data['users']['agent'])
        ->create(['priority' => TicketPriority::High]);
    $this->actingAs($data['users']['agent']);

    $pagination = ticketListProps(['priorite' => 'high,urgent'])['tickets']['pagination'];

    expect($pagination['total'])->toBe(51)
        ->and(urldecode($pagination['nextUrl']))->toContain('priorite=high,urgent')->toContain('page=2');
});

it('keeps an agent outside the chosen team who holds a visible ticket there (Q79)', function () {
    $data = ticketListFixture();
    ['users' => $users, 'teams' => $teams] = $data;
    $teams['Support']->members()->detach($users['agent']);
    $query = ['vue' => 'mon-equipe', 'equipe' => $teams['Support']->id, 'agent_id' => $users['agent']->id];

    // `S4` est fermé : quel que soit le statut.
    $this->actingAs($users['supervisor']);
    $props = ticketListProps($query);
    expect($props['filters']['agentId'])->toBe($users['agent']->id)
        ->and(array_column($props['filterOptions']['agents'], 'name'))->toBe(['Hery R.', 'Ivan Intervenant', 'Olivia Observatrice', 'Sophie Superviseur'])
        ->and(ticketListNames($data, $query))->toBe(['S4', 'S1']);

    // Aucun ticket dans l'équipe choisie : ignoré, comme avant.
    $none = ticketListProps([...$query, 'agent_id' => $users['mamy']->id]);
    expect($none['filters']['agentId'])->toBeNull()
        ->and(array_column($none['filterOptions']['agents'], 'name'))->not->toContain('Mamy');
});

it('keeps an agent outside the chosen team who only holds an open conversation there, with no ticket (Q79)', function () {
    $data = ticketListFixture();
    ['users' => $users, 'teams' => $teams] = $data;
    $conversation = ConversationFactory::new()->inTeam($teams['Support'])->assignedTo($users['mamy'])->create();
    $this->actingAs($users['supervisor']);
    $query = ['vue' => 'mon-equipe', 'equipe' => $teams['Support']->id, 'agent_id' => $users['mamy']->id];

    $props = ticketListProps($query);
    expect($props['filters']['agentId'])->toBe($users['mamy']->id)
        ->and($props['tickets']['pagination']['total'])->toBe(0);

    // Conversation fermée : plus rien à ouvrir, l'agent est de nouveau ignoré.
    $conversation->update(['status' => ConversationStatus::Closed]);
    expect(ticketListProps($query)['filters']['agentId'])->toBeNull();
});

it('ignores an agent whose tickets of the chosen team are not visible (Q79, INV-1)', function () {
    $data = ticketListFixture();
    ['users' => $users, 'teams' => $teams] = $data;
    $teams['Support']->members()->detach($users['agent']);
    $this->actingAs($users['lina']);

    $props = ticketListProps(['vue' => 'mon-equipe', 'equipe' => $teams['Support']->id, 'agent_id' => $users['agent']->id]);

    expect($props['filters']['agentId'])->toBeNull()
        ->and(array_column($props['filterOptions']['agents'], 'name'))->not->toContain('Hery R.');
});

it('ignores unknown filter values without error (E04-REQ-59)', function (string $key, string $value, string $prop, mixed $expected) {
    $data = ticketListFixture();
    $this->actingAs($data['users']['agent']);

    expect(ticketListProps([$key => $value])['filters'][$prop])->toBe($expected)
        ->and(ticketListNames($data, [$key => $value]))->toBe(['L2', 'S4', 'S1']);
})->with([
    ['priorite', 'x', 'priorities', []],
    ['equipe', 'abc', 'teamId', null],
    ['equipe', '999999', 'teamId', null],
    ['agent_id', '-1', 'agentId', null],
    ['en_retard', 'oui', 'overdue', false],
]);

it('offers every team and the members of the chosen team in the menus (E04-REQ-59)', function () {
    $data = ticketListFixture();
    ['users' => $users, 'teams' => $teams] = $data;
    $this->actingAs($users['agent']);

    $options = ticketListProps()['filterOptions'];
    expect(array_column($options['teams'], 'name'))->toBe(['Direction', 'Logistique', 'Support'])
        ->and(array_column($options['agents'], 'name'))->toBe(['Ancien Agent', 'Hery R.', 'Ivan Intervenant', 'Lina', 'Mamy', 'Olivia Observatrice', 'Sophie Superviseur']);

    $direction = ticketListProps(['equipe' => $teams['Direction']->id]);
    expect(array_column($direction['filterOptions']['agents'], 'name'))->toBe(['Ancien Agent', 'Mamy'])
        ->and($direction['filters']['teamId'])->toBe($teams['Direction']->id);

    $foreign = ticketListProps(['equipe' => $teams['Direction']->id, 'agent_id' => $users['agent']->id]);
    expect($foreign['filters']['agentId'])->toBeNull();

    // Une équipe inconnue ne vide pas le menu « Agent » ni le choix de l'agent.
    $unknown = ticketListProps(['equipe' => 999999, 'agent_id' => $users['agent']->id]);
    expect($unknown['filters']['agentId'])->toBe($users['agent']->id)
        ->and($unknown['filterOptions']['agents'])->toHaveCount(7);
});

it('never shows a ticket out of the perimeter through a filter (E04-REQ-60)', function () {
    $data = ticketListFixture();
    $support = $data['teams']['Support']->id;
    $this->actingAs($data['users']['lina']);

    expect(ticketListNames($data, ['vue' => 'mon-equipe', 'equipe' => $support]))->toBe([])
        ->and(ticketListNames($data, ['vue' => 'mes-demandes', 'equipe' => $support]))->toBe(['S5'])
        ->and(ticketListNames($data, ['vue' => 'mon-equipe']))->toBe(['L2', 'L1']);
});

it('filters by agent inside the perimeter (E04-REQ-59, E04-REQ-60)', function () {
    $data = ticketListFixture();
    $query = ['vue' => 'mon-equipe', 'agent_id' => $data['users']['agent']->id];

    $this->actingAs($data['users']['agent']);
    expect(ticketListNames($data, $query))->toBe(['S4', 'S1']);

    $this->actingAs($data['users']['lina']);
    expect(ticketListNames($data, $query))->toBe(['L2']);
});

it('gives the client, the requester, the creation instant and « en retard » on each row (E04-REQ-61)', function () {
    $data = ticketListFixture();
    ['users' => $users, 'teams' => $teams, 'tickets' => $tickets] = $data;
    $this->actingAs($users['agent']);

    $rows = collect(ticketListProps()['tickets']['data']);
    $s1 = $tickets['S1'];

    expect($rows->firstWhere('id', $s1->id))->toBe([
        'id' => $s1->id,
        'number' => $s1->ticket_number,
        'title' => $s1->title,
        'status' => 'open',
        'priority' => 'high',
        'dueAt' => '2026-12-18',
        'team' => ['id' => $teams['Support']->id, 'name' => 'Support'],
        'assignee' => ['id' => $users['agent']->id, 'name' => 'Hery R.'],
        'customer' => ['id' => $s1->customer_id, 'name' => 'Rakoto'],
        'requester' => ['id' => $users['admin']->id, 'name' => 'Admin Test'],
        'createdAt' => '2026-12-01T08:00:00Z',
        'overdue' => true,
    ]);

    $s4 = $rows->firstWhere('id', $tickets['S4']->id);
    expect($s4['overdue'])->toBeFalse()
        ->and($s4['customer'])->toBeNull();
});

it('pages the filtered list and keeps the view and filters in the links (E04-REQ-61)', function () {
    $data = ticketPerimeter();
    $support = $data['teams']['Support'];
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $ids = [];
    for ($i = 0; $i < 55; $i++) {
        $ids[] = TicketFactory::new()->inTeam($support)->assignedTo($data['users']['agent'])
            ->createdAt($base->copy()->addMinutes($i))->create(['due_at' => '2026-12-18'])->id;
    }
    $this->actingAs($data['users']['agent']);
    $query = ['vue' => 'mon-equipe', 'en_retard' => '1'];

    $first = ticketListProps($query)['tickets'];
    $second = ticketListProps([...$query, 'page' => 2])['tickets'];
    $expected = array_reverse($ids);

    expect(array_column($first['data'], 'id'))->toBe(array_slice($expected, 0, 50))
        ->and(array_column($second['data'], 'id'))->toBe(array_slice($expected, 50))
        ->and($first['pagination']['nextUrl'])->toContain('vue=mon-equipe')->toContain('en_retard=1')->toContain('page=2');

    $this->get(route('tickets.index', [...$query, 'page' => 9]))
        ->assertRedirect(route('tickets.index').'?vue=mon-equipe&en_retard=1&page=2');
});

it('counts my new, open and pending tickets in the navigation (E04-REQ-62)', function () {
    $data = ticketPerimeter();
    $support = $data['teams']['Support'];
    foreach (TicketStatus::cases() as $status) {
        TicketFactory::new()->inTeam($support)->assignedTo($data['users']['agent'])->create(['status' => $status]);
    }
    TicketFactory::new()->inTeam($support)->create();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('navigation.openTickets', null));

    $this->actingAs($data['users']['agent']);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('navigation.openTickets', 3));

    $this->actingAs($data['users']['intervenant']);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('navigation.openTickets', 0));
});

it('verifies the story for an agent, a supervisor and an administrator', function (string $user, array $expected, int $counter) {
    $data = ticketListFixture();
    $this->actingAs($data['users'][$user]);

    foreach ($expected as $view => $names) {
        expect(ticketListNames($data, ['vue' => $view]))->toBe($names, $view);
    }

    $props = ticketListProps();
    expect(in_array('tous', $props['filterOptions']['views'], true))->toBe($user === 'admin')
        ->and($props['navigation']['openTickets'])->toBe($counter)
        ->and(ticketListNames($data, ['vue' => 'mon-equipe', 'en_retard' => '1']))->toBe($user === 'admin' ? [] : ['S1']);
})->with([
    'agent' => ['agent', ['mes-tickets' => ['L2', 'S4', 'S1'], 'mes-demandes' => ['D1'], 'mon-equipe' => ['S5', 'S4', 'S3', 'S2', 'S1'], 'non-affectes' => ['S5', 'S2']], 2],
    'supervisor' => ['supervisor', ['mes-tickets' => ['S3'], 'mes-demandes' => ['S2'], 'mon-equipe' => ['S5', 'S4', 'S3', 'S2', 'S1'], 'non-affectes' => ['S5', 'S2']], 0],
    'admin' => ['admin', ['mes-tickets' => [], 'mes-demandes' => ['L1', 'S1'], 'mon-equipe' => [], 'non-affectes' => ['S5', 'L1', 'D2', 'S2']], 0],
]);

it('runs the same number of queries for 3 and for 30 tickets (AD-14)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['admin']);

    $make = fn (int $count) => collect(range(1, $count))->each(fn () => TicketFactory::new()
        ->inTeam($data['teams']['Support'])
        ->assignedTo(User::factory()->create())
        ->forCustomer(CustomerFactory::new()->create())
        ->create(['due_at' => '2026-12-18']));

    $make(3);
    $few = countQueries(route('tickets.index', ['vue' => 'tous']));
    $make(27);

    expect(countQueries(route('tickets.index', ['vue' => 'tous'])))->toBe($few);
});
