<?php

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Message;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Carbon;

/**
 * Props de la liste vues par l'utilisateur connecté.
 *
 * @return array<string, mixed>
 */
function listProps(string $query = ''): array
{
    return inertiaGet(route('conversations.index').$query)->assertOk()->json('props');
}

/**
 * @return list<int>
 */
function listedIds(string $query = ''): array
{
    return array_column(listProps($query)['conversations']['data'], 'id');
}

function listBot(Team $team): TelegramBot
{
    return TelegramBot::factory()->create(['default_team_id' => $team->id]);
}

it('presents a row with its title, preview, counters, team, assignee and priority', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $support = $data['teams']['Support'];
    $chat = TelegramChatFactory::new()->group('Revendeurs Tana')->create(['telegram_bot_id' => listBot($support)->id]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($support)->assignedTo($data['users']['agent'])
        ->withPriority(ConversationPriority::High)->unread(3)->lastMessageAt(Carbon::parse('2026-01-01 10:00:00 UTC'))->create();
    Message::factory()->for($conversation)->create(['content' => 'Colis manquant', 'telegram_date' => Carbon::parse('2026-01-01 10:00:00 UTC')]);
    Message::factory()->for($conversation)->internal($data['users']['agent'])->create(['content' => 'Note privée', 'created_at' => Carbon::parse('2026-01-01 11:00:00 UTC')]);

    $rows = collect(listProps()['conversations']['data'])->keyBy('id');

    expect($rows[$conversation->id])->toBe([
        'id' => $conversation->id,
        'title' => 'Revendeurs Tana',
        'kind' => 'group',
        'topic' => null,
        'status' => 'open',
        'priority' => 'high',
        'team' => ['id' => $support->id, 'name' => 'Support'],
        'assignee' => ['id' => $data['users']['agent']->id, 'name' => 'Hery R.'],
        'unreadCount' => 3,
        'lastMessageAt' => '2026-01-01T10:00:00Z',
        'lastMessage' => ['preview' => 'Colis manquant'],
    ]);
});

it('shows the type of a message without text and cuts a long text at 100 characters', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $location = $data['conversations']['S-open'];
    $long = $data['conversations']['S-closed'];
    Message::factory()->for($location)->ofType(MessageType::Location)->create();
    Message::factory()->for($long)->create(['content' => str_repeat('a', 150)]);

    $rows = collect(listProps()['conversations']['data'])->keyBy('id');

    expect($rows[$location->id]['lastMessage']['preview'])->toBe('Position')
        ->and($rows[$long->id]['lastMessage']['preview'])->toBe(str_repeat('a', 100).'...')
        ->and($rows[$data['conversations']['N-none']->id]['lastMessage'])->toBeNull();
});

it('takes the last message by the thread order and never a note', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $conversation = $data['conversations']['S-open'];
    Message::factory()->for($conversation)->create(['content' => 'Premier', 'telegram_date' => Carbon::parse('2026-01-01 08:00:00 UTC')]);
    Message::factory()->for($conversation)->outgoing($data['users']['agent'])->create(['content' => 'Réponse', 'telegram_date' => null, 'created_at' => Carbon::parse('2026-01-01 09:00:00 UTC')]);
    Message::factory()->for($conversation)->internal($data['users']['agent'])->create(['content' => 'Note', 'created_at' => Carbon::parse('2026-01-01 12:00:00 UTC')]);

    $rows = collect(listProps()['conversations']['data'])->keyBy('id');

    expect($rows[$conversation->id]['lastMessage']['preview'])->toBe('Réponse');
});

it('leaves the assignee null for an unassigned conversation', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);

    $rows = collect(listProps()['conversations']['data'])->keyBy('id');

    expect($rows[$data['conversations']['L-free']->id]['assignee'])->toBeNull()
        ->and($rows[$data['conversations']['L-free']->id]['team']['name'])->toBe('Logistique')
        ->and($rows[$data['conversations']['N-none']->id]['team'])->toBeNull();
});

it('filters by kind, team, agent and unassigned, and echoes the filters', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $c = $data['conversations'];
    $ids = fn (string ...$names): array => collect($names)->map(fn (string $name): int => $c[$name]->id)->sort()->values()->all();
    $sorted = fn (array $values): array => collect($values)->sort()->values()->all();

    expect($sorted(listedIds('?type=group')))->toBe($ids('S-closed'))
        ->and($sorted(listedIds('?type=private')))->toBe($ids('S-open', 'L-assigned', 'L-free', 'N-none'))
        ->and($sorted(listedIds('?equipe='.$data['teams']['Support']->id)))->toBe($ids('S-open', 'S-closed'))
        ->and($sorted(listedIds('?agent_id='.$data['users']['agent']->id)))->toBe($ids('L-assigned'))
        ->and($sorted(listedIds('?non_affectees=1')))->toBe($ids('S-open', 'L-free', 'N-none'));

    // S-open est ouverte et sans agent : elle fait partie des non affectées ; S-closed jamais.
    expect(listProps('?type=group&equipe='.$data['teams']['Support']->id.'&agent_id=7&non_affectees=1')['filters'])->toBe([
        'type' => 'group',
        'teamId' => $data['teams']['Support']->id,
        'agentId' => 7,
        'unassigned' => true,
        'status' => null,
        'priorities' => [],
    ]);
});

it('never lists a closed conversation as unassigned', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);

    expect(listedIds('?non_affectees=1'))->not->toContain($data['conversations']['S-closed']->id);
});

it('ignores invalid filter values and keeps the perimeter for a foreign team', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $props = listProps('?type=xyz&equipe=abc&agent_id=-1&non_affectees=oui');
    $plain = listProps();

    expect($props['filters'])->toBe(['type' => null, 'teamId' => null, 'agentId' => null, 'unassigned' => false, 'status' => null, 'priorities' => []])
        ->and($props['conversations']['data'])->toBe($plain['conversations']['data']);

    expect(listedIds('?equipe='.$data['teams']['Logistique']->id))->toBe([]);
});

it('offers the perimeter teams and their members in the filter menus', function () {
    $data = conversationPerimeter();
    $logistique = $data['teams']['Logistique'];
    $logistique->members()->attach($data['users']['admin']);

    $this->actingAs($data['users']['supervisor']);
    $supervisorMenus = listProps()['filterOptions'];

    $this->actingAs($data['users']['admin']);
    $adminMenus = listProps()['filterOptions'];

    $support = ['Hery R.', 'Ivan Intervenant', 'Olivia Observatrice', 'Sophie Superviseur'];

    expect(array_column($supervisorMenus['teams'], 'name'))->toBe(['Support'])
        ->and(array_column($supervisorMenus['agents'], 'name'))->toBe($support)
        ->and(array_column($adminMenus['teams'], 'name'))->toBe(['Logistique', 'Support'])
        ->and(array_column($adminMenus['agents'], 'name'))->toBe(['Admin Test', ...$support]);
});

it('sorts by last message date with unread first, null dates last, 50 per page', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    Conversation::query()->delete();
    $bot = listBot($data['teams']['Support']);
    $base = Carbon::parse('2026-01-01 00:00:00 UTC');

    $created = [];
    for ($i = 1; $i <= 51; $i++) {
        $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
        $created[$i] = Conversation::factory()->forChat($chat)->lastMessageAt($base->copy()->addMinutes($i))->create();
    }
    $twinDate = $base->copy()->addHours(10);
    $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
    $read = Conversation::factory()->forChat($chat)->lastMessageAt($twinDate)->create();
    $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
    $unread = Conversation::factory()->forChat($chat)->lastMessageAt($twinDate)->unread(2)->create();
    $chat = TelegramChatFactory::new()->forum()->create(['telegram_bot_id' => $bot->id]);
    $topic = Conversation::factory()->forChat($chat)->topic(11, 'Livraisons')->create();

    $first = listProps();
    $second = listProps('?page=2');
    $firstIds = array_column($first['conversations']['data'], 'id');

    expect($firstIds)->toHaveCount(50)
        ->and($firstIds[0])->toBe($unread->id)
        ->and($firstIds[1])->toBe($read->id)
        ->and($firstIds[2])->toBe($created[51]->id)
        ->and($first['conversations']['pagination'])->toBe([
            'currentPage' => 1,
            'lastPage' => 2,
            'total' => 54,
            'prevUrl' => null,
            'nextUrl' => url('/conversations').'?page=2',
        ])
        ->and(array_column($second['conversations']['data'], 'id'))->toBe([$created[3]->id, $created[2]->id, $created[1]->id, $topic->id])
        ->and($second['conversations']['pagination']['prevUrl'])->toBe(url('/conversations').'?page=1');
});

it('keeps the filters and the open conversation in the pagination links', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $bot = listBot($data['teams']['Support']);
    for ($i = 0; $i < 51; $i++) {
        $chat = TelegramChatFactory::new()->group()->create(['telegram_bot_id' => $bot->id]);
        Conversation::factory()->forChat($chat)->lastMessageAt(now()->subMinutes($i))->create();
    }
    $open = $data['conversations']['S-open'];

    $response = inertiaGet(route('conversations.show', $open).'?type=group&fil=3')->assertOk();

    expect($response->json('props.conversations.pagination.nextUrl'))
        ->toBe(url('/conversations/'.$open->id).'?type=group&page=2');
});

it('builds the display names with the fallbacks of Q43', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    Conversation::query()->delete();
    $bot = listBot($data['teams']['Support']);

    $private = function (array $participant) use ($bot): Conversation {
        $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
        if ($participant !== []) {
            TelegramParticipantFactory::new()->create(['telegram_user_id' => $chat->telegram_chat_id, ...$participant]);
        }

        return Conversation::factory()->forChat($chat)->create();
    };
    $username = $private(['first_name' => null, 'last_name' => null, 'username' => 'andry']);
    $noName = $private(['first_name' => null, 'last_name' => null, 'username' => null]);
    $full = $private(['first_name' => 'Andry', 'last_name' => 'Rakoto', 'username' => 'andry']);
    $orphan = $private([]);
    $untitled = Conversation::factory()->forChat(TelegramChatFactory::new()->group(null)->create(['telegram_bot_id' => $bot->id, 'telegram_chat_id' => -1001234]))->create();

    $titles = collect(listProps()['conversations']['data'])->pluck('title', 'id');

    expect($titles[$username->id])->toBe('@andry')
        ->and($titles[$noName->id])->toBe('Participant '.$noName->chat->telegram_chat_id)
        ->and($titles[$full->id])->toBe('Andry Rakoto')
        ->and($titles[$orphan->id])->toBe('Participant '.$orphan->chat->telegram_chat_id)
        ->and($titles[$untitled->id])->toBe('Groupe -1001234');
});

it('labels topics and leaves other conversations without topic', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $bot = listBot($data['teams']['Support']);
    $chat = TelegramChatFactory::new()->forum()->create(['telegram_bot_id' => $bot->id]);
    $named = Conversation::factory()->forChat($chat)->topic(11, 'Livraisons')->create();
    $unnamed = Conversation::factory()->forChat($chat)->topic(12, null)->create();

    $rows = collect(listProps()['conversations']['data'])->keyBy('id');

    expect($rows[$named->id]['topic'])->toBe('# Livraisons')
        ->and($rows[$unnamed->id]['topic'])->toBe('Sujet n° 12')
        ->and($rows[$data['conversations']['S-open']->id]['topic'])->toBeNull();
});

it('counts the open conversations of the perimeter in the navigation', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = listBot($data['teams']['Support']);
    // Le jeu de données donne déjà 2 ouvertes à l'agent : S-open et L-assigned.
    Conversation::factory()->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))->closed()->inTeam($data['teams']['Support'])->create();
    Conversation::factory()->forChat(TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]))->inTeam($data['teams']['Logistique'])->create();

    expect(inertiaGet(route('dashboard'))->json('props.navigation.openConversations'))->toBe(2);
});

it('returns an empty list with its filters when nothing matches', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['observer']);
    Conversation::query()->delete();

    $empty = listProps();
    expect($empty['conversations']['data'])->toBe([])
        ->and($empty['conversations']['pagination']['total'])->toBe(0)
        ->and($empty['filters'])->toBe(['type' => null, 'teamId' => null, 'agentId' => null, 'unassigned' => false, 'status' => null, 'priorities' => []]);

    $filtered = listProps('?type=group');
    expect($filtered['conversations']['data'])->toBe([])
        ->and($filtered['conversations']['pagination']['total'])->toBe(0)
        ->and($filtered['filters']['type'])->toBe('group');
});

it('shows no conversation and no thread on the index', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);

    $props = listProps();

    expect($props['conversation'])->toBeNull()
        ->and($props['thread'])->toBeNull();
});
