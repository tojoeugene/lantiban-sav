<?php

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Models\Conversation;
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

// Les quatre chiffres (F17, E05-REQ-46 à 48) : comptés à la main sur un jeu
// connu, puis comparés au total de la liste qu'ouvre leur lien.

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-19 09:00:00', 'UTC'));
});

/**
 * Éléments des équipes Support, Direction et Logistique et une conversation
 * sans équipe, par-dessus `ticketPerimeter()`. Les commentaires disent ce qui
 * compte.
 *
 * @return array{users: array<string, User>, teams: array<string, Team>}
 */
function dashboardFigures(): array
{
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    ['Support' => $support, 'Direction' => $direction, 'Logistique' => $logistique] = $teams;
    ['agent' => $agent, 'intervenant' => $intervenant] = $users;

    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
    $conversation = fn (?Team $team): ConversationFactory => ConversationFactory::new()
        ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
        ->state(['team_id' => $team?->id]);
    $urgent = ConversationPriority::Urgent;

    $conversation($support)->create();                                              // c1 ouverte, libre
    $conversation($support)->assignedTo($agent)->withPriority($urgent)->create();   // c2 ouverte, Hery, urgente
    $conversation($support)->closed()->withPriority($urgent)->create();             // c3 fermée : jamais comptée
    $conversation($direction)->withPriority($urgent)->create();                     // c4 Direction, libre, urgente
    $conversation($logistique)->assignedTo($agent)->create();                       // c5 Logistique, Hery
    $conversation(null)->withPriority($urgent)->create();                           // c6 sans équipe, libre, urgente
    $conversation($direction)->closed()->create();                                  // c7 fermée

    $ticket = fn (Team $team): TicketFactory => TicketFactory::new()->inTeam($team);
    $mine = fn (): TicketFactory => $ticket($support)->assignedTo($intervenant);

    $mine()->create(['status' => TicketStatus::Open, 'due_at' => '2026-12-18']);                       // t1 en retard
    $mine()->create(['priority' => TicketPriority::Urgent]);                                           // t2 urgent
    $mine()->create(['status' => TicketStatus::Pending, 'priority' => TicketPriority::Urgent]);        // t3 urgent
    $mine()->create(['status' => TicketStatus::Open, 'due_at' => '2026-12-30']);                       // t4
    $ticket($support)->create();                                                                       // t5 libre
    $mine()->create(['status' => TicketStatus::Resolved, 'priority' => TicketPriority::Urgent, 'due_at' => '2026-12-01']); // t6 résolu
    $ticket($direction)->create(['status' => TicketStatus::Open]);                                     // t7 Direction
    $ticket($direction)->createdBy($agent)->create(['status' => TicketStatus::Open]);                  // t8 demandé par Hery
    $ticket($logistique)->create(['status' => TicketStatus::Open]);                                    // t9 Logistique
    $ticket($support)->create(['status' => TicketStatus::Closed]);                                     // t10 fermé

    return $data;
}

/**
 * Props du tableau de bord du compte connecté.
 *
 * @return array<string, mixed>
 */
function dashboardProps(string $url = '/'): array
{
    return inertiaGet($url)->assertOk()->json('props');
}

/**
 * @return array<string, int> chiffre par clé de tuile, dans l'ordre affiché
 */
function dashboardCounts(): array
{
    return array_column(dashboardProps()['tiles'], 'count', 'key');
}

/**
 * @return array<string, string> adresse par clé de tuile
 */
function dashboardLinks(): array
{
    return array_column(dashboardProps()['tiles'], 'url', 'key');
}

/**
 * Total de la liste (conversations ou tickets) qu'ouvre une adresse.
 */
function openedTotal(string $url): int
{
    $props = inertiaGet($url)->assertOk()->json('props');

    return ($props['conversations'] ?? $props['tickets'])['pagination']['total'];
}

dataset('figures by role', [
    'admin' => ['admin', ['openConversations' => 5, 'unassignedConversations' => 3, 'urgentConversations' => 3, 'openTickets' => 8]],
    'supervisor' => ['supervisor', ['openConversations' => 2, 'unassignedConversations' => 1, 'urgentConversations' => 1, 'openTickets' => 5]],
    'agent' => ['agent', ['openConversations' => 3, 'unassignedConversations' => 1, 'urgentConversations' => 1, 'openTickets' => 6]],
    'observer' => ['observer', ['openConversations' => 2, 'unassignedConversations' => 1, 'urgentConversations' => 1, 'openTickets' => 5]],
    'intervenant' => ['intervenant', ['myOpenTickets' => 4, 'myOverdueTickets' => 1, 'myUrgentTickets' => 2, 'teamUnassignedTickets' => 1]],
]);

it('counts the perimeter of each role, without the foreign items (E05-REQ-46, E05-REQ-47)', function (string $user, array $expected) {
    $data = dashboardFigures();
    $this->actingAs($data['users'][$user]);

    expect(dashboardCounts())->toBe($expected);
})->with('figures by role');

it('opens from each figure a list with the same total (E05-REQ-48)', function (string $user, array $expected) {
    $data = dashboardFigures();
    $this->actingAs($data['users'][$user]);

    foreach (dashboardLinks() as $key => $url) {
        expect(openedTotal($url))->toBe($expected[$key], $key);
    }
})->with('figures by role');

it('builds each link from the filters of the list (E05-REQ-48)', function () {
    $data = dashboardFigures();

    $this->actingAs($data['users']['agent']);
    expect(dashboardLinks())->toBe([
        'openConversations' => route('conversations.index', ['statut' => 'open']),
        'unassignedConversations' => route('conversations.index', ['non_affectees' => '1']),
        'urgentConversations' => route('conversations.index', ['statut' => 'open', 'priorite' => 'urgent']),
        'openTickets' => route('tickets.index', ['vue' => 'perimetre', 'statut' => 'new,open,pending']),
    ]);

    $this->actingAs($data['users']['admin']);
    expect(dashboardLinks()['openTickets'])->toBe(route('tickets.index', ['vue' => 'tous', 'statut' => 'new,open,pending']));

    $this->actingAs($data['users']['intervenant']);
    expect(dashboardLinks())->toBe([
        'myOpenTickets' => route('tickets.index', ['statut' => 'new,open,pending']),
        'myOverdueTickets' => route('tickets.index', ['statut' => 'new,open,pending', 'en_retard' => '1']),
        'myUrgentTickets' => route('tickets.index', ['statut' => 'new,open,pending', 'priorite' => 'urgent']),
        'teamUnassignedTickets' => route('tickets.index', ['vue' => 'non-affectes', 'statut' => 'new,open,pending']),
    ]);
});

it('computes the figures again on a partial reload, from the database (AD-14)', function () {
    $data = dashboardFigures();
    $this->actingAs($data['users']['agent']);

    expect(dashboardCounts()['openConversations'])->toBe(3);

    Conversation::query()->whereNotNull('assigned_user_id')->update(['status' => 'closed']);

    $props = $this->get('/', [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'Dashboard',
        'X-Inertia-Partial-Data' => 'tiles,lists,navigation',
    ])->assertOk()->json('props');

    expect($props['tiles'][0])->toMatchArray(['key' => 'openConversations', 'count' => 1])
        ->and($props)->toHaveKeys(['lists', 'navigation'])
        ->and($props)->not->toHaveKey('now');
});

it('offers « Tout mon périmètre » without global access: every visible ticket (E05-REQ-48)', function () {
    $data = dashboardFigures();
    $this->actingAs($data['users']['agent']);
    $visible = Ticket::query()->visibleTo($data['users']['agent'])->pluck('id')->sort()->values()->all();

    $props = dashboardProps(route('tickets.index', ['vue' => 'perimetre']));
    $listed = collect($props['tickets']['data'])->pluck('id')->sort()->values()->all();

    expect($props['filters']['view'])->toBe('perimetre')
        ->and($listed)->toBe($visible)
        ->and($visible)->toHaveCount(8)
        ->and($props['filterOptions']['views'])->toBe(['mes-tickets', 'mes-demandes', 'mon-equipe', 'non-affectes', 'perimetre']);

    $all = dashboardProps(route('tickets.index', ['vue' => 'tous']));
    expect($all['filters']['view'])->toBe('mes-tickets')
        ->and($all['tickets']['pagination']['total'])->toBe(0);
});

it('shows « Tous » when « Tout mon périmètre » is opened with global access (Q78)', function () {
    $data = dashboardFigures();
    $this->actingAs($data['users']['admin']);

    $props = dashboardProps(route('tickets.index', ['vue' => 'perimetre']));

    expect($props['filters']['view'])->toBe('tous')
        ->and($props['tickets']['pagination']['total'])->toBe(10)
        ->and($props['filterOptions']['views'])->toBe(['mes-tickets', 'mes-demandes', 'mon-equipe', 'non-affectes', 'tous']);
});
