<?php

use App\Domain\Conversations\Actions\MarkConversationRead;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Messages\Models\Message;
use Database\Factories\AttachmentFactory;
use Database\Factories\TelegramBotFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TelegramChatMemberFactory;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * INV-1 : liste, détail, compteur et messages lus partagent un seul périmètre.
 * Ensembles attendus, par compte, parmi S-open, S-closed, L-assigned, L-free et
 * N-none (R17).
 *
 * @return array<string, array{0: string, 1: list<string>, 2: int}>
 */
function perimeterExpectations(): array
{
    return [
        'admin' => ['admin', ['S-open', 'S-closed', 'L-assigned', 'L-free', 'N-none'], 4],
        'supervisor' => ['supervisor', ['S-open', 'S-closed'], 1],
        'observer' => ['observer', ['S-open', 'S-closed'], 1],
        'agent' => ['agent', ['S-open', 'S-closed', 'L-assigned'], 2],
    ];
}

function sortedIds(array $ids): array
{
    sort($ids);

    return $ids;
}

it('gives each role the same perimeter in the list, the detail, the counter and the messages', function (string $who, array $visible, int $open) {
    $data = conversationPerimeter();
    $all = $data['conversations'];
    foreach ($all as $conversation) {
        Message::factory()->for($conversation)->create();
    }
    $user = $data['users'][$who];
    $this->actingAs($user);

    $expectedIds = sortedIds(array_map(fn (string $name): int => $all[$name]->id, $visible));

    $listed = inertiaGet(route('conversations.index'))->assertOk()->assertJsonPath('component', 'conversations/Index');
    expect(sortedIds(array_column($listed->json('props.conversations.data'), 'id')))->toBe($expectedIds)
        ->and($listed->json('props.conversations.pagination.total'))->toBe(count($visible))
        ->and($listed->json('props.navigation.openConversations'))->toBe($open);

    $okIds = [];
    foreach ($all as $name => $conversation) {
        $status = inertiaGet(route('conversations.show', $conversation))->status();
        expect($status)->toBe(in_array($name, $visible, true) ? 200 : 404, "{$who} on {$name}");
        if ($status === 200) {
            $okIds[] = $conversation->id;
        }
    }
    expect(sortedIds($okIds))->toBe($expectedIds);

    $messageConversationIds = Message::visibleTo($user)->pluck('conversation_id')->all();
    expect(sortedIds($messageConversationIds))->toBe($expectedIds);

    // Le compteur est celui des conversations ouvertes de cet ensemble.
    expect(Conversation::query()->visibleTo($user)->open()->count())->toBe($open);
})->with(perimeterExpectations());

it('covers the five roles with the same invariants', function () {
    $covered = [...array_keys(perimeterExpectations()), 'intervenant'];

    expect($covered)->toEqualCanonicalizing(array_map(fn (RoleName $role): string => $role->value, RoleName::cases()))
        ->and($covered)->toHaveCount(5);
});

it('answers 403 before any lookup to the user without conversations.view, and reads nothing', function () {
    $data = conversationPerimeter();
    $all = $data['conversations'];
    $intervenant = $data['users']['intervenant'];
    foreach ($all as $conversation) {
        Message::factory()->for($conversation)->create();
    }
    $all['S-open']->forceFill(['unread_count' => 3])->save();
    $this->actingAs($intervenant);

    $urls = [route('conversations.index'), '/conversations/999999'];
    foreach ($all as $conversation) {
        $urls[] = route('conversations.show', $conversation);
    }

    foreach ($urls as $url) {
        $response = inertiaGet($url)->assertForbidden()->assertJsonPath('component', 'errors/Forbidden');
        expect($response->json('props.auth.permissions'))->not->toContain(Permission::ConversationsView->value)
            ->and($response->json('props'))->not->toHaveKeys(['conversations', 'conversation', 'thread']);
    }

    // Même invariants que les autres rôles : aucune conversation, aucun message, compteur nul.
    expect(Message::visibleTo($intervenant)->count())->toBe(0)
        ->and(Conversation::query()->visibleTo($intervenant)->count())->toBe(0)
        ->and(inertiaGet(route('dashboard'))->json('props.navigation.openConversations'))->toBeNull()
        ->and($all['S-open']->fresh()->unread_count)->toBe(3);
});

it('shares a null counter with the user who cannot read conversations', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['intervenant']);

    $response = inertiaGet(route('dashboard'))->assertOk();

    expect($response->json('props.navigation.openConversations'))->toBeNull()
        ->and($response->json('props.auth.permissions'))->not->toContain(Permission::ConversationsView->value);
});

it('redirects a guest to the login page', function () {
    $data = conversationPerimeter();

    $this->get(route('conversations.index'))->assertRedirect(route('login'));
    $this->get(route('conversations.show', $data['conversations']['S-open']))->assertRedirect(route('login'));
});

it('answers 404 outside the perimeter or for a missing id, and leaves the unread count alone', function () {
    $data = conversationPerimeter();
    $free = $data['conversations']['L-free'];
    $this->actingAs($data['users']['agent']);

    inertiaGet(route('conversations.show', $free))->assertNotFound();
    inertiaGet('/conversations/999999')->assertNotFound();
    inertiaGet('/conversations/99999999999999999999')->assertNotFound();

    expect($free->fresh()->unread_count)->toBe(3);
});

it('lets the policy check a permission and the perimeter, never a role name', function () {
    $data = conversationPerimeter();
    $own = $data['conversations']['S-open'];
    $outside = $data['conversations']['L-free'];
    $users = $data['users'];

    expect($users['agent']->can('view', $own))->toBeTrue()
        ->and($users['agent']->can('reply', $own))->toBeTrue()
        ->and($users['agent']->can('addNote', $own))->toBeTrue()
        ->and($users['agent']->can('view', $outside))->toBeFalse()
        ->and($users['agent']->can('reply', $outside))->toBeFalse()
        ->and($users['agent']->can('addNote', $outside))->toBeFalse()
        ->and($users['observer']->can('view', $own))->toBeTrue()
        ->and($users['observer']->can('reply', $own))->toBeFalse()
        ->and($users['observer']->can('addNote', $own))->toBeFalse()
        ->and($users['intervenant']->can('view', $own))->toBeFalse()
        ->and($users['admin']->can('view', $outside))->toBeTrue()
        ->and($users['admin']->can('reply', $outside))->toBeTrue();
});

it('shows a conversation assigned to the agent even when it belongs to another team', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    inertiaGet(route('conversations.show', $data['conversations']['L-assigned']))->assertOk();
    expect($data['users']['agent']->can('view', $data['conversations']['L-assigned']))->toBeTrue();
});

/**
 * Nombre de requêtes SQL d'une visite.
 */
function countQueries(string $url): int
{
    // Première visite à blanc : elle charge le rôle du compte, une fois pour toutes.
    inertiaGet($url)->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    inertiaGet($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('runs the same number of queries for 3 and for 30 visible conversations', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $support = $data['teams']['Support'];
    $bot = TelegramBotFactory::new()->create(['default_team_id' => $support->id]);

    $make = function (int $index) use ($bot, $support, $data) {
        $state = ['private', 'group', 'forum'][$index % 3];
        $chat = TelegramChatFactory::new()->{$state}()->create(['telegram_bot_id' => $bot->id]);
        if ($state === 'private') {
            TelegramParticipantFactory::new()->create(['telegram_user_id' => $chat->telegram_chat_id]);
        }
        $conversation = Conversation::factory()->forChat($chat)->inTeam($support)->unread($index % 2)->create([
            'last_message_at' => now()->subMinutes($index),
            'assigned_user_id' => $index % 2 === 0 ? $data['users']['agent']->id : null,
            'telegram_message_thread_id' => $state === 'forum' ? 10 + $index : null,
            'topic_name' => $state === 'forum' ? "Sujet {$index}" : null,
        ]);
        Message::factory()->for($conversation)->count(2)->create();
        Message::factory()->for($conversation)->internal($data['users']['agent'])->create();
    };

    // Les cinq conversations du jeu de données comptent déjà dans la mesure.
    foreach (range(1, 3) as $index) {
        $make($index);
    }
    $few = countQueries(route('conversations.index'));

    foreach (range(4, 30) as $index) {
        $make($index);
    }
    $many = countQueries(route('conversations.index'));

    expect($many)->toBe($few);
});

it('runs the same number of queries for a thread of 5 and of 50 messages', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $bot = TelegramBotFactory::new()->create(['default_team_id' => $data['teams']['Support']->id]);
    $chat = TelegramChatFactory::new()->group('Revendeurs')->create(['telegram_bot_id' => $bot->id]);
    $conversation = Conversation::factory()->forChat($chat)->inTeam($data['teams']['Support'])->create();
    TelegramChatMemberFactory::new()->count(3)->create(['telegram_chat_id' => $chat->id]);

    $add = function (int $count) use ($conversation, $data) {
        for ($i = 0; $i < $count; $i++) {
            $quoted = Message::factory()->for($conversation)->create();
            $message = Message::factory()->for($conversation)->create(['reply_to_message_id' => $quoted->id]);
            AttachmentFactory::new()->pending()->create(['message_id' => $message->id]);
            Message::factory()->for($conversation)->outgoing($data['users']['agent'])->create();
        }
    };

    $add(2); // 6 messages
    $few = countQueries(route('conversations.show', $conversation));
    $add(16); // 54 messages
    $many = countQueries(route('conversations.show', $conversation));

    expect($many)->toBe($few);
});

it('marks a conversation read with a single UPDATE and no other write', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['L-free'];

    DB::flushQueryLog();
    DB::enableQueryLog();
    (new MarkConversationRead)->handle($conversation);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toStartWith('update "conversations" set "unread_count" = ?')
        ->and($conversation->fresh()->unread_count)->toBe(0);
});

/**
 * Requêtes SQL d'une visite Inertia, avec les en-têtes ajoutés.
 *
 * @param  array<string, string>  $headers
 * @return array{queries: list<string>, response: TestResponse}
 */
function loggedVisit(string $url, array $headers = []): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = test()->get($url, [...inertiaHeaders(), ...$headers])->assertOk();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return ['queries' => $queries, 'response' => $response];
}

it('skips the list, the menus and the context on a partial reload of the thread', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $conversation = $data['conversations']['S-open'];
    Message::factory()->for($conversation)->count(3)->create();
    $url = route('conversations.show', $conversation);
    inertiaGet($url)->assertOk(); // chauffe : le rôle du compte se charge une fois

    $full = loggedVisit($url);
    $partial = loggedVisit($url, [
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'thread',
    ]);
    // Lecture des équipes du périmètre : une seule, partagée par la requête.
    $teamReads = fn (array $queries): int => collect($queries)->filter(fn (string $sql): bool => str_contains($sql, 'from "teams" inner join "team_members"'))->count();
    $touches = fn (array $queries, string $needle): bool => collect($queries)->contains(fn (string $sql): bool => str_contains($sql, $needle));

    expect($partial['response']->json('props.thread.messages'))->toHaveCount(3)
        ->and($partial['response']->json('props'))->not->toHaveKeys(['conversations', 'filters', 'filterOptions', 'conversation'])
        ->and($touches($full['queries'], 'last_message_id'))->toBeTrue()
        ->and($touches($partial['queries'], 'last_message_id'))->toBeFalse()
        ->and($teamReads($partial['queries']))->toBe(1)
        ->and($touches($partial['queries'], 'telegram_chat_members'))->toBeFalse()
        ->and(count($partial['queries']))->toBeLessThan(count($full['queries']));
});

it('redirects a page beyond the last one to the last page, keeping the filters and the open conversation', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $bot = TelegramBotFactory::new()->create(['default_team_id' => $data['teams']['Support']->id]);
    foreach (range(1, 51) as $i) {
        $chat = TelegramChatFactory::new()->group()->create(['telegram_bot_id' => $bot->id]);
        Conversation::factory()->forChat($chat)->lastMessageAt(now()->subMinutes($i))->create();
    }
    $open = $data['conversations']['S-open'];

    // 51 groupes + S-closed = 52 groupes : 2 pages.
    $this->get(route('conversations.index').'?type=group&page=9')->assertRedirect(url('/conversations').'?type=group&page=2');
    $this->get(route('conversations.show', $open).'?type=group&page=9&fil=2')->assertRedirect(url('/conversations/'.$open->id).'?type=group&page=2');
    // Un seul résultat : la dernière page est la première, sans paramètre de page.
    $this->get(route('conversations.index').'?type=private&equipe='.$data['teams']['Support']->id.'&page=5')
        ->assertRedirect(url('/conversations').'?type=private&equipe='.$data['teams']['Support']->id);
    // Liste réellement vide : pas de redirection, état vide.
    $this->get(route('conversations.index').'?type=private&equipe='.$data['teams']['Logistique']->id.'&agent_id=999&page=3')->assertOk();
});

it('keeps the filter URL keys of PHP and of the page in step', function () {
    $page = (string) file_get_contents(resource_path('js/pages/conversations/Index.vue'));

    foreach ([
        ConversationFilters::KEY_KIND,
        ConversationFilters::KEY_TEAM,
        ConversationFilters::KEY_AGENT,
        ConversationFilters::KEY_UNASSIGNED,
    ] as $key) {
        expect($page)->toContain("{$key}?:", "query.{$key} =");
    }
});
