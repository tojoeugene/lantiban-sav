<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * Charge de l'équipe (F17, E05-REQ-52 à 55, Q69, Q79) : les nombres, comptés à
 * la main, puis comparés au total de la liste qu'ouvre leur lien.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-19 09:00:00', 'UTC'));
});

/**
 * `assignmentPerimeter()` (Hery aussi dans Logistique, superviseur Sophie dans
 * Support seulement), « Zoé » désactivée hors de Support, et des tickets. Les
 * commentaires disent ce qui compte dans Support. Conversations ouvertes de
 * Support : `C` (Hery), une à Lova, qui n'en est pas membre.
 *
 * @return array{users: array<string, User>, teams: array<string, Team>}
 */
function workloadFigures(): array
{
    $data = assignmentPerimeter();
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $data['users']['zoe'] = User::factory()->withRole(RoleName::Agent)->inactive()->create(['name' => 'Zoé']);
    ['agent' => $hery, 'intervenant' => $ivan, 'ancien' => $ancien, 'zoe' => $zoe, 'lova' => $lova] = $data['users'];
    $logistique->members()->attach($hery);

    $chat = TelegramChatFactory::new()->private()->create([
        'telegram_bot_id' => $data['conversations']['S-open']->chat->telegram_bot_id,
    ]);
    ConversationFactory::new()->forChat($chat)->inTeam($support)->assignedTo($lova)->create();

    $ticket = fn (Team $team, User $holder, array $attributes = []): Ticket => TicketFactory::new()
        ->inTeam($team)->assignedTo($holder)->create($attributes);

    $ticket($support, $hery, ['priority' => TicketPriority::High]);                                                  // nouveau, haute
    $ticket($support, $hery, ['status' => TicketStatus::Open, 'priority' => TicketPriority::Urgent, 'due_at' => '2026-12-18']); // ouvert, urgent, en retard
    $ticket($support, $hery, ['status' => TicketStatus::Pending, 'due_at' => '2026-12-30']);                        // en attente
    $ticket($support, $hery, ['status' => TicketStatus::Resolved, 'priority' => TicketPriority::Urgent, 'due_at' => '2026-12-01']); // jamais compté
    $ticket($support, $hery, ['status' => TicketStatus::Closed, 'priority' => TicketPriority::High]);              // jamais compté
    $ticket($logistique, $hery, ['status' => TicketStatus::Open, 'priority' => TicketPriority::Urgent, 'due_at' => '2026-12-18']);
    $ticket($support, $ivan);                                                                                        // nouveau
    $ticket($support, $ancien, ['status' => TicketStatus::Open]);
    $ticket($support, $ancien, ['status' => TicketStatus::Pending]);
    $ticket($support, $zoe);                                                                                         // désactivée et retirée

    return $data;
}

/**
 * Visite de la charge, sur l'équipe donnée ou sans `equipe`.
 */
function visitWorkload(mixed $team = null): TestResponse
{
    return inertiaGet(route('workload', $team === null ? [] : ['equipe' => $team instanceof Team ? $team->id : $team]));
}

/**
 * @return array<string, mixed>
 */
function workloadProps(mixed $team = null): array
{
    return visitWorkload($team)->assertOk()->json('props');
}

/**
 * Lignes par nom, dans l'ordre affiché : mention et nombres (« conversations »
 * nul pour « — »).
 *
 * @param  array<string, mixed>  $props
 * @return array<string, array{state: string|null, counts: array<string, int|null>}>
 */
function workloadLines(array $props): array
{
    $lines = [];
    foreach ($props['members'] as $member) {
        $lines[$member['name']] = [
            'state' => $member['state'],
            'counts' => array_map(fn (?array $cell): ?int => $cell['count'] ?? null, $member['counts']),
        ];
    }

    return $lines;
}

/**
 * @return array<string, int|null> dans l'ordre des colonnes, total à la fin
 */
function workloadCounts(?int $conversations, int $new = 0, int $open = 0, int $pending = 0, int $pressing = 0, int $overdue = 0): array
{
    return [
        'conversations' => $conversations,
        'new' => $new,
        'open' => $open,
        'pending' => $pending,
        'pressing' => $pressing,
        'overdue' => $overdue,
        'total' => $new + $open + $pending,
    ];
}

it('opens the screen to the administrator and the supervisor only (E05-REQ-52)', function (string $user, int $status) {
    $data = ticketPerimeter();
    $this->actingAs($data['users'][$user]);

    $this->get(route('workload'))->assertStatus($status);
})->with([
    'admin' => ['admin', 200],
    'supervisor' => ['supervisor', 200],
    'agent' => ['agent', 403],
    'intervenant' => ['intervenant', 403],
    'observer' => ['observer', 403],
]);

it('sends a guest to the login page (E05-REQ-52)', function () {
    $this->get(route('workload'))->assertRedirect(route('login'));
});

it('counts one row per member, for the chosen team only (E05-REQ-53, E05-REQ-54)', function (string $user) {
    $data = workloadFigures();
    $this->actingAs($data['users'][$user]);

    $props = workloadProps($data['teams']['Support']);

    expect($props['team'])->toBe(['id' => $data['teams']['Support']->id, 'name' => 'Support'])
        ->and(workloadLines($props))->toBe([
            // Membres actifs par nom, puis les autres comptes, dans le même ordre.
            'Fanja' => ['state' => null, 'counts' => workloadCounts(0)],
            'Hery R.' => ['state' => null, 'counts' => workloadCounts(1, new: 1, open: 1, pending: 1, pressing: 2, overdue: 1)],
            'Ivan Intervenant' => ['state' => null, 'counts' => workloadCounts(null, new: 1)],
            'Lina' => ['state' => null, 'counts' => workloadCounts(0)],
            'Olivia Observatrice' => ['state' => null, 'counts' => workloadCounts(null)],
            'Sophie Superviseur' => ['state' => null, 'counts' => workloadCounts(0)],
            'Ancien Agent' => ['state' => 'disabled', 'counts' => workloadCounts(0, open: 1, pending: 1)],
            'Lova' => ['state' => 'former', 'counts' => workloadCounts(1)],
            'Zoé' => ['state' => 'disabled', 'counts' => workloadCounts(0, new: 1)],
        ])
        ->and(array_column($props['members'], 'role'))->toBe([
            'agent', 'agent', 'intervenant', 'supervisor', 'observer', 'supervisor', 'agent', 'agent', 'agent',
        ]);
})->with(['supervisor', 'admin']);

it('opens from every number a list with the same total (E05-REQ-55)', function (string $user) {
    $data = workloadFigures();
    $this->actingAs($data['users'][$user]);
    $opened = 0;

    foreach (workloadProps($data['teams']['Support'])['members'] as $member) {
        foreach (array_filter($member['counts']) as $key => $cell) {
            expect(openedTotal($cell['url']))->toBe($cell['count'], "{$member['name']} {$key}");
            $opened++;
        }
    }

    // Neuf lignes de sept nombres, moins les deux « — ».
    expect($opened)->toBe(61);
})->with(['supervisor', 'admin']);

it('builds each link from the filters of the list, on the view of the reader (E05-REQ-55)', function () {
    $data = workloadFigures();
    $support = $data['teams']['Support']->id;
    $hery = $data['users']['agent']->id;
    $links = fn (): array => array_map(
        fn (array $cell): string => $cell['url'],
        collect(workloadProps($support)['members'])->firstWhere('id', $hery)['counts'],
    );
    $tickets = fn (string $view, array $query): string => route('tickets.index', ['vue' => $view, ...$query]);
    $of = ['equipe' => $support, 'agent_id' => $hery];

    $this->actingAs($data['users']['supervisor']);
    expect($links())->toBe([
        'conversations' => route('conversations.index', [...$of, 'statut' => 'open']),
        'new' => $tickets('mon-equipe', ['statut' => 'new', ...$of]),
        'open' => $tickets('mon-equipe', ['statut' => 'open', ...$of]),
        'pending' => $tickets('mon-equipe', ['statut' => 'pending', ...$of]),
        'pressing' => $tickets('mon-equipe', ['statut' => 'new,open,pending', 'priorite' => 'high,urgent', ...$of]),
        'overdue' => $tickets('mon-equipe', ['statut' => 'new,open,pending', ...$of, 'en_retard' => '1']),
        'total' => $tickets('mon-equipe', ['statut' => 'new,open,pending', ...$of]),
    ]);

    $this->actingAs($data['users']['admin']);
    expect($links()['new'])->toBe($tickets('tous', ['statut' => 'new', ...$of]));
});

it('drops the row of a disabled member once nothing is in progress (E05-REQ-53)', function () {
    $data = workloadFigures();
    $this->actingAs($data['users']['supervisor']);
    Ticket::query()->whereIn('assigned_user_id', [$data['users']['ancien']->id, $data['users']['zoe']->id])
        ->update(['status' => TicketStatus::Resolved]);

    expect(array_keys(workloadLines(workloadProps($data['teams']['Support']))))
        ->not->toContain('Ancien Agent', 'Zoé')
        ->toContain('Fanja', 'Lova');
});

it('counts a ticket as overdue from midnight in the display timezone (E05-REQ-53, INV-5)', function (string $instant, int $overdue) {
    $data = ticketPerimeter();
    TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($data['users']['agent'])->create(['due_at' => '2026-12-10']);
    $this->travelTo(Carbon::parse($instant, 'UTC'));
    $this->actingAs($data['users']['supervisor']);

    expect(workloadLines(workloadProps())['Hery R.']['counts']['overdue'])->toBe($overdue);
})->with([
    'the 10th at 23:59 in Madagascar' => ['2026-12-10 20:59:00', 0],
    'the 11th at 00:00 in Madagascar' => ['2026-12-10 21:00:00', 1],
]);

it('selects the first followed team by name, or the one of the address (E05-REQ-54)', function () {
    $data = assignmentPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $direction = Team::query()->create(['name' => 'Direction']);

    $this->actingAs($users['lina']);
    $props = workloadProps();
    expect(array_column($props['teams'], 'name'))->toBe(['Logistique', 'Support'])
        ->and($props['team']['name'])->toBe('Logistique')
        ->and(workloadProps($teams['Support'])['team']['name'])->toBe('Support');

    $this->actingAs($users['supervisor']);
    expect(array_column(workloadProps()['teams'], 'name'))->toBe(['Support'])
        ->and(workloadProps()['team']['name'])->toBe('Support');

    $this->actingAs($users['admin']);
    expect(array_column(workloadProps()['teams'], 'name'))->toBe(['Direction', 'Logistique', 'Support'])
        ->and(workloadProps()['team']['name'])->toBe('Direction')
        ->and(workloadProps($direction)['members'])->toBe([]);
});

it('finds no team outside the ones the user follows (E05-REQ-54)', function (Closure $value) {
    $data = assignmentPerimeter();
    $this->actingAs($data['users']['supervisor']);

    visitWorkload($value($data['teams']))->assertNotFound();
})->with([
    'foreign' => [fn (array $teams) => $teams['Logistique']->id],
    'unknown' => [fn (array $teams) => 999999],
    'not a number' => [fn (array $teams) => 'abc'],
    'padded number' => [fn (array $teams) => '0'.$teams['Support']->id],
    'array' => [fn (array $teams) => [$teams['Support']->id]],
]);

it('shows no team to a supervisor without one (E05-REQ-54)', function () {
    $data = ticketPerimeter();
    actingAsRole(RoleName::Supervisor);

    expect(workloadProps())->toMatchArray(['teams' => [], 'team' => null, 'members' => [], 'unassigned' => null]);

    visitWorkload($data['teams']['Support'])->assertNotFound();
    visitWorkload(5)->assertNotFound();
});

it('shows no team to the administrator when none exists (E05-REQ-54)', function () {
    actingAsRole(RoleName::Admin);

    expect(workloadProps())->toMatchArray(['teams' => [], 'team' => null, 'members' => [], 'unassigned' => null]);
});

it('reloads the rows and the free tickets live, and loses a team that leaves the perimeter (AD-5, E05-REQ-54)', function () {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $this->actingAs($users['supervisor']);
    $reload = fn (): TestResponse => $this->get(route('workload', ['equipe' => $teams['Support']->id]), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'Workload',
        'X-Inertia-Partial-Data' => 'members,unassigned,navigation',
    ]);

    $props = $reload()->assertOk()->json('props');
    expect($props)->toHaveKeys(['members', 'unassigned', 'navigation'])
        ->not->toHaveKeys(['teams', 'team']);

    $teams['Support']->members()->detach($users['supervisor']);

    $reload()->assertNotFound();
});

it('lists the free tickets in progress of the team, the most pressing first, 50 at most (E05-REQ-56)', function () {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $minute = 0;
    $free = function (array $attributes = [], ?Team $team = null) use ($teams, $base, &$minute): int {
        return TicketFactory::new()->inTeam($team ?? $teams['Support'])
            ->createdAt($base->copy()->addMinutes($minute++))->create($attributes)->id;
    };

    $normal = array_map(fn (): int => $free(), range(1, 48));
    $high = $free(['priority' => TicketPriority::High, 'status' => TicketStatus::Pending]);
    $highDue = $free(['priority' => TicketPriority::High, 'due_at' => '2026-12-25']);
    $urgent = $free(['priority' => TicketPriority::Urgent, 'status' => TicketStatus::Open]);
    $late = $free(['priority' => TicketPriority::Low, 'due_at' => '2026-12-18']);
    $free(['status' => TicketStatus::Resolved, 'priority' => TicketPriority::Urgent]);
    $free(['priority' => TicketPriority::Urgent], $teams['Direction']);

    $this->actingAs($users['supervisor']);
    $unassigned = workloadProps($teams['Support'])['unassigned'];

    expect($unassigned['total'])->toBe(52)
        ->and($unassigned['canAssign'])->toBeTrue()
        ->and(array_column($unassigned['rows'], 'id'))->toBe([$late, $urgent, $highDue, $high, ...array_slice($normal, 0, 46)])
        ->and($unassigned['rows'][0]['overdue'])->toBeTrue()
        ->and($unassigned['url'])->toBe(route('tickets.index', ['vue' => 'non-affectes', 'statut' => 'new,open,pending', 'equipe' => $teams['Support']->id]))
        ->and(openedTotal($unassigned['url']))->toBe(52);
});

it('runs the same number of queries for 3 and for 30 members and tickets (AD-14)', function () {
    $data = ticketPerimeter();
    $support = $data['teams']['Support'];
    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id])->id;
    $this->actingAs($data['users']['admin']);

    $make = function (int $count) use ($support, $bot): void {
        foreach (range(1, $count) as $ignored) {
            $member = User::factory()->withRole(RoleName::Agent)->create();
            $support->members()->attach($member);
            TicketFactory::new()->inTeam($support)->assignedTo($member)->create(['due_at' => '2026-12-18', 'priority' => TicketPriority::High]);
            TicketFactory::new()->inTeam($support)->create(['due_at' => '2026-12-18']);
            ConversationFactory::new()->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot]))
                ->inTeam($support)->assignedTo($member)->create();
        }
    };
    $url = route('workload', ['equipe' => $support->id]);

    $make(3);
    $few = countQueries($url);
    $make(27);

    expect(countQueries($url))->toBe($few)
        ->and(workloadProps($support)['unassigned']['total'])->toBe(30);
});
