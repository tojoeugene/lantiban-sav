<?php

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Support\Carbon;

// Filtres « statut » et « priorite » de la liste des conversations
// (E05-REQ-48, Q68, Q78).

/**
 * `conversationPerimeter()` sans ses conversations, avec une conversation de
 * Support par couple statut et priorité, et une urgente de Logistique.
 *
 * @return array{
 *     data: array<string, mixed>,
 *     ids: array<string, int>
 * }
 */
function filterFixture(): array
{
    $data = conversationPerimeter();
    Conversation::query()->delete();
    $support = $data['teams']['Support'];
    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);

    $ids = [];
    $minute = 0;
    $make = function (Team $team, ConversationPriority $priority, bool $closed) use ($bot, &$minute): int {
        $factory = ConversationFactory::new()
            ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
            ->inTeam($team)->withPriority($priority)
            ->lastMessageAt(Carbon::parse('2026-12-01 08:00:00', 'UTC')->addMinutes($minute++));

        return ($closed ? $factory->closed() : $factory)->create()->id;
    };

    foreach (ConversationPriority::cases() as $priority) {
        $ids["open-{$priority->value}"] = $make($support, $priority, false);
        $ids["closed-{$priority->value}"] = $make($support, $priority, true);
    }
    $ids['logistique'] = $make($data['teams']['Logistique'], ConversationPriority::Urgent, false);

    return ['data' => $data, 'ids' => $ids];
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function filteredProps(array $query): array
{
    return inertiaGet(route('conversations.index', $query))->assertOk()->json('props');
}

/**
 * Noms des conversations listées, du plus récent au plus ancien message.
 *
 * @param  array<string, int>  $ids
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function filteredNames(array $ids, array $query): array
{
    $names = array_flip($ids);

    return array_map(fn (array $row): string => $names[$row['id']], filteredProps($query)['conversations']['data']);
}

it('filters by status and by one or several priorities, combined with the team', function () {
    ['data' => $data, 'ids' => $ids] = filterFixture();
    $this->actingAs($data['users']['admin']);
    $team = $data['teams']['Support']->id;

    expect(filteredNames($ids, ['statut' => 'closed']))->toBe(['closed-urgent', 'closed-high', 'closed-normal', 'closed-low'])
        ->and(filteredNames($ids, ['priorite' => 'urgent']))->toBe(['logistique', 'closed-urgent', 'open-urgent'])
        ->and(filteredNames($ids, ['statut' => 'open', 'priorite' => 'high,urgent', 'equipe' => $team]))->toBe(['open-urgent', 'open-high'])
        // Écrites dans l'ordre de l'énumération, sans doublon.
        ->and(filteredProps(['priorite' => 'urgent,high,urgent', 'statut' => 'open'])['filters'])->toMatchArray([
            'status' => 'open',
            'priorities' => ['high', 'urgent'],
        ]);
});

it('keeps the status and priority filters in the pagination and on an opened row', function () {
    ['data' => $data] = filterFixture();
    $support = $data['teams']['Support'];
    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
    for ($i = 0; $i < 55; $i++) {
        ConversationFactory::new()
            ->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))
            ->inTeam($support)->withPriority(ConversationPriority::High)
            ->lastMessageAt(Carbon::parse('2026-12-02 08:00:00', 'UTC')->addMinutes($i))->create();
    }
    $this->actingAs($data['users']['admin']);
    $query = ['equipe' => $support->id, 'statut' => 'open', 'priorite' => 'high,urgent'];

    $first = filteredProps($query)['conversations'];
    $second = filteredProps([...$query, 'page' => 2]);

    // 55 créées, plus « open-high » et « open-urgent » de Support.
    expect($first['pagination']['total'])->toBe(57)
        ->and($second['conversations']['data'])->toHaveCount(7)
        ->and($first['pagination']['nextUrl'])->toContain('statut=open')->toContain('priorite=high%2Curgent')->toContain('page=2')
        ->and($second['conversations']['pagination']['prevUrl'])->toContain('statut=open')->toContain('priorite=high%2Curgent');

    $row = $second['conversations']['data'][0]['id'];
    $opened = inertiaGet(route('conversations.show', ['conversation' => $row, ...$query, 'page' => 2]))->assertOk()->json('props');

    expect($opened['filters'])->toMatchArray(['status' => 'open', 'priorities' => ['high', 'urgent'], 'teamId' => $support->id])
        ->and($opened['conversations']['pagination']['prevUrl'])->toContain('/conversations/'.$row.'?')->toContain('statut=open')->toContain('priorite=high%2Curgent');

    $this->get(route('conversations.index', [...$query, 'page' => 9]))
        ->assertRedirect(route('conversations.index', [...$query, 'page' => 2]));
});

it('ignores unknown status and priority values without error', function (array $query, ?string $status, array $priorities) {
    ['data' => $data, 'ids' => $ids] = filterFixture();
    $this->actingAs($data['users']['admin']);

    $props = filteredProps($query);
    // La même liste que sans la valeur inconnue.
    $plain = filteredProps($priorities === [] ? [] : ['priorite' => implode(',', $priorities)]);

    expect($props['filters']['status'])->toBe($status)
        ->and($props['filters']['priorities'])->toBe($priorities)
        ->and($props['conversations']['data'])->toBe($plain['conversations']['data']);
})->with([
    'unknown status' => [['statut' => 'inconnu'], null, []],
    'one unknown priority' => [['priorite' => 'urgent,x'], null, ['urgent']],
    'only unknown priorities' => [['priorite' => 'x,y'], null, []],
    'arrays' => [['statut' => ['open'], 'priorite' => ['urgent']], null, []],
]);

it('gives an empty list for « Non affectées » with the status « Fermée » (Q78)', function () {
    ['data' => $data] = filterFixture();
    $this->actingAs($data['users']['admin']);

    $props = filteredProps(['non_affectees' => '1', 'statut' => 'closed']);

    expect($props['conversations']['data'])->toBe([])
        ->and($props['conversations']['pagination']['total'])->toBe(0)
        ->and($props['filters'])->toMatchArray(['unassigned' => true, 'status' => 'closed']);
});

it('never shows a conversation out of the perimeter through these filters (INV-1)', function () {
    ['data' => $data, 'ids' => $ids] = filterFixture();
    $this->actingAs($data['users']['agent']);

    expect(filteredNames($ids, ['statut' => 'open', 'priorite' => 'urgent']))->toBe(['open-urgent']);
});
