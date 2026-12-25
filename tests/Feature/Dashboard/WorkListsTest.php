<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\ConversationFactory;
use Database\Factories\CustomerFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// Les listes de travail du tableau de bord (E05-REQ-49 à 51, Q68, Q78) et la
// prise d'un ticket libre depuis celui-ci. Les lectures passent par
// `inertiaGet` : les rangées sont lues comme le navigateur les reçoit.

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-19 09:00:00', 'UTC'));
});

/**
 * @return array<string, mixed>
 */
function workLists(string $url = '/'): array
{
    return inertiaGet($url)->assertOk()->json('props.lists');
}

/**
 * @param  array{rows: list<array{title: string}>}  $list
 * @return list<string>
 */
function rowTitles(array $list): array
{
    return array_column($list['rows'], 'title');
}

it('sorts my tasks: overdue, then priority, then due date, then age (E05-REQ-49)', function () {
    $data = ticketPerimeter();
    $agent = $data['users']['agent'];
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $make = function (string $title, TicketPriority $priority, ?string $due, int $minute) use ($data, $agent, $base): void {
        TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($agent)
            ->createdAt($base->copy()->addMinutes($minute))
            ->create(['title' => $title, 'priority' => $priority, 'due_at' => $due, 'status' => TicketStatus::Open]);
    };

    // Créés dans le désordre : ni l'identifiant ni la date de création ne donnent l'ordre attendu.
    $make('sans échéance, récent', TicketPriority::Normal, null, 20);
    $make('normal, échéance lointaine', TicketPriority::Normal, '2027-01-15', 1);
    $make('en retard, bas', TicketPriority::Low, '2026-12-18', 2);
    $make('basse', TicketPriority::Low, '2026-12-19', 3);
    $make('haute', TicketPriority::High, null, 4);
    $make('normal, échéance proche', TicketPriority::Normal, '2026-12-20', 5);
    $make('urgent', TicketPriority::Urgent, null, 6);
    $make('sans échéance, ancien', TicketPriority::Normal, null, 10);
    $make('en retard, urgent', TicketPriority::Urgent, '2026-12-18', 7);

    $this->actingAs($agent);

    expect(rowTitles(workLists()['tasks']))->toBe([
        'en retard, urgent',
        'en retard, bas',
        'urgent',
        'haute',
        'normal, échéance proche',
        'normal, échéance lointaine',
        'sans échéance, ancien',
        'sans échéance, récent',
        'basse',
    ]);
});

it('shows 10 tasks with their total, whatever the page of the address (E05-REQ-49)', function () {
    $data = ticketPerimeter();
    $agent = $data['users']['agent'];
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $titles = [];
    for ($i = 1; $i <= 12; $i++) {
        $titles[] = "Tâche {$i}";
        TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($agent)
            ->createdAt($base->copy()->addMinutes($i))->create(['title' => "Tâche {$i}"]);
    }
    // Hors « Mes tâches » : résolu, fermé, à un collègue, sans responsable.
    TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($agent)->create(['status' => TicketStatus::Resolved]);
    TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($agent)->create(['status' => TicketStatus::Closed]);
    TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($data['users']['supervisor'])->create();
    TicketFactory::new()->inTeam($data['teams']['Support'])->create();
    $this->actingAs($agent);

    $tasks = workLists()['tasks'];

    expect($tasks['total'])->toBe(12)
        ->and(rowTitles($tasks))->toBe(array_slice($titles, 0, 10))
        ->and(rowTitles(workLists('/?page=2')['tasks']))->toBe(rowTitles($tasks))
        ->and($tasks['url'])->toBe(route('tickets.index', ['statut' => 'new,open,pending']))
        ->and(inertiaGet($tasks['url'])->json('props.tickets.pagination.total'))->toBe(12);
});

it('turns a task overdue at midnight in Madagascar, not before (E05-REQ-49, INV-5)', function () {
    $data = ticketPerimeter();
    $intervenant = $data['users']['intervenant'];
    $support = $data['teams']['Support'];
    TicketFactory::new()->inTeam($support)->assignedTo($intervenant)->create(['title' => 'urgent', 'priority' => TicketPriority::Urgent]);
    TicketFactory::new()->inTeam($support)->assignedTo($intervenant)->create(['title' => 'dû le 10', 'due_at' => '2026-12-10']);
    $this->actingAs($intervenant);
    $read = fn (): array => inertiaGet('/')->assertOk()->json('props');

    // 10 décembre 23:59 à Antananarivo (UTC+3).
    $this->travelTo(Carbon::parse('2026-12-10 20:59:00', 'UTC'));
    $before = $read();

    // 11 décembre 00:00.
    $this->travelTo(Carbon::parse('2026-12-10 21:00:00', 'UTC'));
    $after = $read();

    $overdue = fn (array $props): int => array_column($props['tiles'], 'count', 'key')['myOverdueTickets'];

    expect($overdue($before))->toBe(0)
        ->and(rowTitles($before['lists']['tasks']))->toBe(['urgent', 'dû le 10'])
        ->and(array_column($before['lists']['tasks']['rows'], 'overdue'))->toBe([false, false])
        ->and($overdue($after))->toBe(1)
        ->and(rowTitles($after['lists']['tasks']))->toBe(['dû le 10', 'urgent'])
        ->and(array_column($after['lists']['tasks']['rows'], 'overdue'))->toBe([true, false]);
});

it('lists in « Mes demandes » what was given to others or to nobody (E05-REQ-50)', function () {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $agent = $users['agent'];
    $base = Carbon::parse('2026-12-01 08:00:00', 'UTC');
    $mine = fn (int $minute): TicketFactory => TicketFactory::new()->inTeam($teams['Direction'])->createdBy($agent)
        ->createdAt($base->copy()->addMinutes($minute));

    $mine(1)->assignedTo($users['mamy'])->create(['title' => 'confiée à Direction']);
    $mine(2)->create(['title' => 'sans responsable']);
    $mine(3)->assignedTo($agent)->create(['title' => 'que je me suis affectée']);
    $mine(4)->assignedTo($users['mamy'])->create(['title' => 'résolue', 'status' => TicketStatus::Resolved]);
    TicketFactory::new()->inTeam($teams['Support'])->create(['title' => 'demandée par un autre']);
    $this->actingAs($agent);

    $requests = workLists()['requests'];

    expect(rowTitles($requests))->toBe(['confiée à Direction', 'sans responsable'])
        ->and($requests['total'])->toBe(2)
        // « Tout voir » ouvre la vue du même nom, qui compte aussi le ticket pris par l'auteur (Q78).
        ->and($requests['url'])->toBe(route('tickets.index', ['vue' => 'mes-demandes', 'statut' => 'new,open,pending']))
        ->and(inertiaGet($requests['url'])->json('props.tickets.pagination.total'))->toBe(3);
});

it('sorts « Mes demandes » like my tasks (Q78)', function () {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $mine = fn (): TicketFactory => TicketFactory::new()->inTeam($teams['Direction'])->createdBy($users['agent']);
    $mine()->create(['title' => 'normal']);
    $mine()->create(['title' => 'urgent', 'priority' => TicketPriority::Urgent]);
    $mine()->create(['title' => 'en retard', 'due_at' => '2026-12-18']);
    $this->actingAs($users['agent']);

    expect(rowTitles(workLists()['requests']))->toBe(['en retard', 'urgent', 'normal']);
});

it('lists my open conversations, latest message first (E05-REQ-50)', function () {
    $data = conversationPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $agent = $users['agent'];
    $bot = TelegramBot::factory()->create(['default_team_id' => $teams['Support']->id]);
    $mine = fn (int $minute): ConversationFactory => ConversationFactory::new()
        ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
        ->inTeam($teams['Support'])->assignedTo($agent)
        ->lastMessageAt(Carbon::parse('2026-12-01 08:00:00', 'UTC')->addMinutes($minute));

    $ids = [];
    for ($i = 1; $i <= 11; $i++) {
        $ids[] = $mine($i)->create()->id;
    }
    $mine(30)->closed()->create();
    $latest = $mine(20)->unread(2)->withPriority(ConversationPriority::High)->create();
    $this->actingAs($agent);

    // `L-assigned` du jeu de données est aussi à Hery, sans dernier message : en fin de liste.
    $conversations = workLists()['conversations'];
    $expected = [$latest->id, ...array_reverse($ids)];
    $opened = inertiaGet($conversations['url'])->assertOk()->json('props.conversations');

    expect($conversations['total'])->toBe(13)
        ->and(array_column($conversations['rows'], 'id'))->toBe(array_slice($expected, 0, 10))
        ->and($conversations['rows'][0])->toMatchArray(['id' => $latest->id, 'unreadCount' => 2, 'priority' => 'high', 'team' => ['id' => $teams['Support']->id, 'name' => 'Support']])
        ->and($conversations['url'])->toBe(route('conversations.index', ['agent_id' => $agent->id, 'statut' => 'open']))
        ->and($opened['pagination']['total'])->toBe(13)
        ->and(array_column(array_slice($opened['data'], 0, 10), 'id'))->toBe(array_column($conversations['rows'], 'id'));
});

it('gives each role its lists (E05-REQ-50, E05-REQ-51)', function (string $user, array $present) {
    $data = ticketPerimeter();
    $this->actingAs($data['users'][$user]);

    $lists = workLists();

    expect(array_keys($lists))->toBe(['tasks', 'conversations', 'requests', 'unassigned'])
        ->and(array_keys(array_filter($lists, fn (mixed $list): bool => $list !== null)))->toBe($present);
})->with([
    'admin' => ['admin', ['tasks', 'conversations', 'requests']],
    'supervisor' => ['supervisor', ['tasks', 'conversations', 'requests']],
    'agent' => ['agent', ['tasks', 'conversations', 'requests']],
    // Ne peut pas répondre ; ne voit pas les conversations : « Non affectés dans mon équipe » (Q78).
    'intervenant' => ['intervenant', ['tasks', 'requests', 'unassigned']],
]);

it('shows a read-only account the figures without any work list, even as assignee (E05-REQ-50)', function () {
    $data = ticketPerimeter();
    $observer = $data['users']['observer'];
    TicketFactory::new()->inTeam($data['teams']['Support'])->assignedTo($observer)->createdBy($observer)->create();
    $this->actingAs($observer);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('lists', null)
        ->has('tiles', 4));
});

it('lets the intervenant take a free ticket of the team from the dashboard (E05-REQ-47, E05-REQ-51)', function () {
    $data = assignmentTickets();
    ['users' => $users, 'teams' => $teams] = $data;
    $intervenant = $users['intervenant'];
    $mine = fn (): TicketFactory => TicketFactory::new()->inTeam($teams['Support'])->assignedTo($intervenant);
    $mine()->create(['due_at' => '2026-12-18']);
    $mine()->create(['priority' => TicketPriority::Urgent]);
    $mine()->create(['priority' => TicketPriority::Urgent]);
    $mine()->create();
    $free = $data['tickets']['F'];
    $this->actingAs($intervenant);
    $read = fn (): array => inertiaGet('/')->assertOk()->json('props');
    $counts = fn (array $props): array => array_values(array_column($props['tiles'], 'count'));

    $before = $read();
    expect($counts($before))->toBe([4, 1, 2, 1])
        ->and($before['lists']['unassigned']['canSelfAssign'])->toBeTrue()
        ->and(array_column($before['lists']['unassigned']['rows'], 'id'))->toBe([$free->id]);

    $this->from('/')->post(route('tickets.assignment.self', $free))->assertRedirect('/');

    $after = $read();
    $line = ticketAssignmentLines($free)->last();

    expect($counts($after))->toBe([5, 1, 2, 0])
        ->and($after['lists']['unassigned']['rows'])->toBe([])
        ->and($after['lists']['unassigned']['total'])->toBe(0)
        ->and(array_column($after['lists']['tasks']['rows'], 'id'))->toContain($free->id)
        // Écrite par le service partagé (INV-7) : affectation et historique.
        ->and($line->user_id)->toBe($intervenant->id)
        ->and($line->assigned_by)->toBe($intervenant->id)
        ->and(ActivityLog::query()->where('subject_id', $free->id)->where('action', 'ticket.assigned')->where('user_id', $intervenant->id)->count())->toBe(1);
});

it('writes nothing when a colleague was faster, and drops the row (E05-REQ-51)', function () {
    $data = assignmentTickets();
    ['users' => $users] = $data;
    $free = $data['tickets']['F'];
    $this->actingAs($users['agent']);
    takeTicket($free)->assertSessionHasNoErrors();
    $lines = ticketAssignmentLines($free)->count();
    $logged = ActivityLog::query()->count();

    $this->actingAs($users['intervenant']);
    $this->from('/')->post(route('tickets.assignment.self', $free))
        ->assertRedirect('/')
        // « Hery R. » ne reçoit pas un second point.
        ->assertSessionHasErrors(['assignment' => Str::finish("Ce ticket est déjà affecté à {$users['agent']->name}", '.')]);

    expect(ticketAssignmentLines($free))->toHaveCount($lines)
        ->and(ActivityLog::query()->count())->toBe($logged)
        ->and($free->refresh()->assigned_user_id)->toBe($users['agent']->id)
        ->and(workLists()['unassigned']['rows'])->toBe([]);
});

it('verifies the story: figures equal the lists, tasks overdue then urgent first, a free ticket taken', function () {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $bot = TelegramBot::factory()->create(['default_team_id' => $teams['Support']->id]);
    foreach ([$teams['Support'], $teams['Direction'], $teams['Logistique'], null] as $team) {
        ConversationFactory::new()
            ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
            ->withPriority(ConversationPriority::Urgent)
            ->create(['team_id' => $team?->id]);
    }
    foreach (['Support', 'Direction', 'Logistique'] as $name) {
        $team = $teams[$name];
        TicketFactory::new()->inTeam($team)->create(['status' => TicketStatus::Open]);
        foreach (['agent', 'intervenant'] as $who) {
            TicketFactory::new()->inTeam($team)->assignedTo($users[$who])->create(['title' => "normal {$who} {$name}"]);
            TicketFactory::new()->inTeam($team)->assignedTo($users[$who])->create(['title' => "urgent {$who} {$name}", 'priority' => TicketPriority::Urgent]);
            TicketFactory::new()->inTeam($team)->assignedTo($users[$who])->create(['title' => "retard {$who} {$name}", 'due_at' => '2026-12-18']);
        }
    }
    $expected = [
        'admin' => ['conversations' => 4, 'tickets' => Ticket::query()->count()],
        'supervisor' => ['conversations' => 1],
        'agent' => ['conversations' => 1],
        'observer' => ['conversations' => 1],
    ];

    foreach (['admin', 'supervisor', 'agent', 'observer', 'intervenant'] as $name) {
        $user = $users[$name];
        $this->actingAs($user);

        foreach (inertiaGet('/')->assertOk()->json('props.tiles') as $tile) {
            $props = inertiaGet($tile['url'])->assertOk()->json('props');
            $total = ($props['conversations'] ?? $props['tickets'])['pagination']['total'];

            expect($tile['count'])->toBe($total, "{$name} {$tile['key']}");

            if ($tile['key'] === 'openConversations') {
                expect($tile['count'])->toBe($expected[$name]['conversations'], $name);
            }

            if ($tile['key'] === 'openTickets') {
                expect($tile['count'])->toBe(Ticket::query()->visibleTo($user)->count(), $name);
            }
        }
    }

    foreach (['agent', 'intervenant'] as $who) {
        $this->actingAs($users[$who]);
        $titles = rowTitles(workLists()['tasks']);
        $kinds = array_map(fn (string $title): string => strtok($title, ' '), $titles);

        expect($kinds)->toBe([...array_fill(0, 3, 'retard'), ...array_fill(0, 3, 'urgent'), ...array_fill(0, 3, 'normal')], $who);
    }

    $free = workLists()['unassigned']['rows'][0];
    $this->post(route('tickets.assignment.self', $free['id']))->assertSessionHasNoErrors();

    expect(Ticket::query()->findOrFail($free['id'])->assigned_user_id)->toBe($users['intervenant']->id)
        ->and(workLists()['unassigned']['rows'])->toBe([]);
});

it('runs the same number of queries for 3 and for 30 items (AD-14)', function (string $role) {
    $data = ticketPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;
    $user = $users[$role];
    $support = $teams['Support'];
    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
    $this->actingAs($user);

    // Chaque tour remplit les quatre listes : tâches, conversations, demandes, tickets libres.
    $make = fn (int $count) => collect(range(1, $count))->each(function (int $i) use ($user, $support, $bot) {
        $ticket = fn (): TicketFactory => TicketFactory::new()->inTeam($support)->forCustomer(CustomerFactory::new()->create());
        $ticket()->assignedTo($user)->create(['due_at' => '2026-12-18']);
        $ticket()->createdBy($user)->assignedTo(User::factory()->create())->create();
        $ticket()->create();
        ConversationFactory::new()
            ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
            ->inTeam($support)->assignedTo($user)->create();
    });

    $make(3);
    $few = countQueries('/');
    $make(27);

    expect(countQueries('/'))->toBe($few)
        ->and(workLists()['tasks']['rows'])->toHaveCount(10);
})->with(['agent', 'intervenant']);
