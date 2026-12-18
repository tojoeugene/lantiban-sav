<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Les tests Feature et Unit tournent sur PostgreSQL (`sav_test`), jamais sur SQLite
| (INV-6), et repartent d'une base vide à chaque test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Un compte actif avec le rôle donné, connecté pour la suite du test.
 */
function actingAsRole(RoleName $role): User
{
    $user = User::factory()->withRole($role)->create();

    test()->actingAs($user);

    return $user;
}

/**
 * Réponse Telegram enregistrée dans `tests/Fixtures/telegram/api/{name}.json`.
 * Le texte `{webhook_url}` n'est pas encore remplacé.
 *
 * @return array<string, mixed>
 */
function telegramFixture(string $name): array
{
    $json = (string) file_get_contents(base_path("tests/Fixtures/telegram/api/{$name}.json"));

    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Simule la Bot API depuis les fixtures. Chaque méthode (`getMe`, `setWebhook`,
 * `getWebhookInfo`) reçoit le nom d'une fixture, ou une liste utilisée dans
 * l'ordre (la dernière se répète). Une méthode non listée n'est pas simulée :
 * la requête échoue par la garde `Http::preventStrayRequests()`.
 *
 * `{webhook_url}` devient `$webhookUrl`, ou l'adresse du dernier `setWebhook`
 * accepté (les identifiants de bot ne repartent pas de zéro entre les tests).
 *
 * @param  array<string, string|list<string>>  $methodToFixture
 */
function fakeTelegram(array $methodToFixture, ?string $webhookUrl = null): void
{
    $queues = array_map(fn ($names): array => array_values((array) $names), $methodToFixture);
    $lastWebhookUrl = null;

    Http::fake(function (Request $request) use (&$queues, &$lastWebhookUrl, $webhookUrl) {
        if (preg_match('#^https://api\.telegram\.org/bot[^/]+/(\w+)$#', $request->url(), $matches) !== 1) {
            return null;
        }

        $method = $matches[1];

        if (! isset($queues[$method])) {
            return null;
        }

        $name = count($queues[$method]) > 1 ? array_shift($queues[$method]) : $queues[$method][0];
        $path = base_path("tests/Fixtures/telegram/api/{$name}.json");
        $body = str_replace('{webhook_url}', $webhookUrl ?? $lastWebhookUrl ?? '', (string) file_get_contents($path));
        $json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $ok = ($json['ok'] ?? false) === true;

        if ($method === 'setWebhook' && $ok) {
            $lastWebhookUrl = $request['url'];
        }

        return Http::response($json, $ok ? 200 : ($json['error_code'] ?? 500));
    });
}

/**
 * Update enregistré dans `tests/Fixtures/telegram/updates/{name}.json`.
 *
 * @return array<string, mixed>
 */
function telegramUpdate(string $name): array
{
    $json = (string) file_get_contents(base_path("tests/Fixtures/telegram/updates/{$name}.json"));

    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Poste un update sur le webhook du bot, comme Telegram : corps JSON brut,
 * sans session ni jeton CSRF, avec l'en-tête secret seulement s'il est donné.
 *
 * @param  array<mixed>|string  $body  tableau (encodé en JSON) ou corps brut
 */
function postTelegramUpdate(TelegramBot $bot, array|string $body, ?string $secret, bool $acceptJson = true): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($acceptJson) {
        $server['HTTP_ACCEPT'] = 'application/json';
    }

    if ($secret !== null) {
        $server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = $secret;
    }

    return test()->call(
        'POST',
        "/webhooks/telegram/{$bot->id}",
        [],
        [],
        [],
        $server,
        is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR),
    );
}

/**
 * Bot de test avec un secret webhook déclaré.
 */
function telegramBotWithSecret(string $secret = 'test-webhook-secret-0123456789'): TelegramBot
{
    return TelegramBot::factory()->create(['webhook_secret' => $secret]);
}

/**
 * Reçoit un update de `tests/Fixtures/telegram/updates/` sur le webhook du bot
 * (file `sync` : traité avant le retour). `$tweak` modifie le tableau décodé
 * avant l'envoi, pour varier une fixture sans en ajouter une presque
 * identique.
 *
 * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $tweak
 */
function receiveTelegramUpdate(TelegramBot $bot, string $fixture, ?Closure $tweak = null, string $secret = 'test-webhook-secret-0123456789'): void
{
    $update = telegramUpdate($fixture);

    postTelegramUpdate($bot, $tweak === null ? $update : $tweak($update), $secret)->assertOk();
}

/**
 * Fait tourner le vrai worker 3 fois (file `database`), en avançant l'horloge
 * au-delà du délai entre deux tentatives.
 */
function runWorkerThreeTimes(): void
{
    for ($run = 0; $run < 3; $run++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);
        test()->travel(1)->minutes();
    }
}

/**
 * En-têtes d'une visite Inertia : la réponse est le JSON de la page
 * (`component`, `props`) au lieu du HTML.
 *
 * @return array<string, string>
 */
function inertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())];
}

/**
 * Visite Inertia d'une adresse, comme le ferait le navigateur.
 */
function inertiaGet(string $url): TestResponse
{
    return test()->get($url, inertiaHeaders());
}

/**
 * Jeu de données « périmètre » de la story 3.1 : équipes Support et
 * Logistique, un compte par rôle (l'administrateur sans équipe ; les autres
 * dans Support) et cinq conversations. Les comptes et les conversations sont
 * indexés par nom.
 *
 * @return array{
 *     users: array<string, User>,
 *     teams: array<string, Team>,
 *     conversations: array<string, Conversation>
 * }
 */
function conversationPerimeter(): array
{
    $support = Team::query()->create(['name' => 'Support']);
    $logistique = Team::query()->create(['name' => 'Logistique']);

    $users = [
        'admin' => User::factory()->admin()->create(['name' => 'Admin Test']),
        'supervisor' => User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Sophie Superviseur']),
        'agent' => User::factory()->withRole(RoleName::Agent)->create(['name' => 'Hery R.']),
        'observer' => User::factory()->withRole(RoleName::Observer)->create(['name' => 'Olivia Observatrice']),
        'intervenant' => User::factory()->withRole(RoleName::Intervenant)->create(['name' => 'Ivan Intervenant']),
    ];

    foreach (['supervisor', 'agent', 'observer', 'intervenant'] as $name) {
        $support->members()->attach($users[$name]);
    }

    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
    $chat = fn (string $state) => TelegramChatFactory::new()->{$state}()->create(['telegram_bot_id' => $bot->id]);
    $conversation = fn (string $kind, ?Team $team) => ConversationFactory::new()
        ->forChat($chat($kind))
        ->state(['team_id' => $team?->id]);

    return [
        'users' => $users,
        'teams' => ['Support' => $support, 'Logistique' => $logistique],
        'conversations' => [
            'S-open' => $conversation('private', $support)->create(),
            'S-closed' => $conversation('group', $support)->closed()->create(),
            'L-assigned' => $conversation('private', $logistique)->assignedTo($users['agent'])->create(),
            'L-free' => $conversation('private', $logistique)->unread(3)->create(),
            'N-none' => $conversation('private', null)->create(),
        ],
    ];
}

/**
 * Comptes qui peuvent répondre à S-open (302) et ceux qui ne le peuvent pas
 * (403), selon la matrice R17 : partagé par l'enregistrement et la relance.
 */
dataset('reply roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Conversation de test pour l'envoi : discussion privée 5550001, ou groupe à
 * sujets -1001234 et sujet 12. Le token du bot est connu, pour vérifier qu'il
 * ne fuit jamais.
 */
function outboundConversation(bool $forum = false, ?TelegramBot $bot = null): Conversation
{
    $bot ??= TelegramBot::factory()->create(['token_encrypted' => '7100000001:TEST-outbound-secret-token']);
    $chat = TelegramChatFactory::new()
        ->{$forum ? 'forum' : 'private'}()
        ->create(['telegram_bot_id' => $bot->id, 'telegram_chat_id' => $forum ? -1001234 : 5550001]);
    $conversation = ConversationFactory::new()->forChat($chat);

    return ($forum ? $conversation->topic(12, 'Sujet de test') : $conversation)->create();
}

/**
 * Exécute une fois le job d'envoi d'un chat (identifiant interne), avec les
 * interactions de file simulées : `assertReleased(n)` dit l'attente demandée.
 */
function runSendJob(int $chatId): SendPendingMessages
{
    $job = (new SendPendingMessages($chatId))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

/**
 * Poste une réponse sur une conversation, comme le composeur.
 *
 * @param  array<string, mixed>  $data
 */
function storeReply(Conversation $conversation, array $data = ['content' => 'Bonjour']): TestResponse
{
    return test()->post(route('conversations.replies.store', $conversation), $data);
}

/**
 * Comptes qui peuvent ajouter une note à S-open (302) et ceux qui ne le
 * peuvent pas (403), selon R17. Séparé de `reply roles` : une ligne de la
 * matrice peut changer seule.
 */
dataset('note roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent changer le statut ou la priorité de S-open (302) et
 * ceux qui ne le peuvent pas (403), selon R17.
 */
dataset('conversation update roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Poste une note interne sur une conversation, comme le composeur.
 *
 * @param  array<string, mixed>  $data
 */
function storeNote(Conversation $conversation, array $data = ['content' => 'Client rappelé']): TestResponse
{
    return test()->post(route('conversations.notes.store', $conversation), $data);
}

/**
 * Demande un statut explicite (`open` ou `closed`) pour une conversation.
 */
function putStatus(Conversation $conversation, mixed $value): TestResponse
{
    return test()->put(route('conversations.status.update', $conversation), ['status' => $value]);
}

/**
 * Demande une priorité explicite pour une conversation.
 */
function putPriority(Conversation $conversation, mixed $value): TestResponse
{
    return test()->put(route('conversations.priority.update', $conversation), ['priority' => $value]);
}
