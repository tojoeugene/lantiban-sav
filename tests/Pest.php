<?php

use App\Domain\Assignments\Models\ConversationAssignment;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\CannedResponses\Models\CannedResponse;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Tags\Models\Tag;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\Telegram\FetchTelegramAttachment;
use App\Jobs\Telegram\SendPendingMessages;
use Carbon\CarbonImmutable;
use Database\Factories\AttachmentFactory;
use Database\Factories\ConversationFactory;
use Database\Factories\CustomerFactory;
use Database\Factories\MessageFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TelegramChatMemberFactory;
use Database\Factories\TelegramParticipantFactory;
use Database\Factories\TicketFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mime\MimeTypes;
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

// Les fichiers temporaires des téléversements de test sont effacés après chaque test.
pest()->afterEach(function () {
    tempFile();
})->in('Feature', 'Unit');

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
 * Fait tourner une fois le vrai worker (file `database`) sur une file. Un
 * `Queue::fake([…])` partiel a remplacé le gestionnaire de files : le worker
 * lirait la fausse file, vide. On remet donc le vrai gestionnaire ; les jobs
 * non simulés y avaient déjà été poussés.
 */
function runQueueWorkerOnce(string $queue): void
{
    if (Queue::isFake()) {
        Queue::clearResolvedInstance('queue');
        app()->forgetInstance('queue');
        app()->forgetInstance('queue.worker');
    }

    Artisan::call('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true]);
}

/**
 * Fait tourner le vrai worker 3 fois (file `database`), en avançant l'horloge
 * au-delà du délai entre deux tentatives (60 s au plus pour les fichiers).
 */
function runWorkerThreeTimes(string $queue = 'telegram-inbound'): void
{
    for ($run = 0; $run < 3; $run++) {
        runQueueWorkerOnce($queue);
        test()->travel(2)->minutes();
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
 * Total de la liste (conversations ou tickets) qu'ouvre une adresse.
 */
function openedTotal(string $url): int
{
    $props = inertiaGet($url)->assertOk()->json('props');

    return ($props['conversations'] ?? $props['tickets'])['pagination']['total'];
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

/**
 * Simule le téléchargement des fichiers (`https://api.telegram.org/file/…`)
 * depuis `tests/Fixtures/files/`. Une chaîne sert ce fichier en 200, un entier
 * est un code d'erreur ; la dernière réponse se répète. Une adresse hors
 * `/file/` n'est pas simulée (`fakeTelegram` s'en charge).
 *
 * @param  list<string|int>  $responses
 */
function fakeTelegramFile(array $responses): void
{
    $queue = array_values($responses);

    Http::fake(function (Request $request) use (&$queue) {
        if (! str_starts_with($request->url(), 'https://api.telegram.org/file/')) {
            return null;
        }

        $next = count($queue) > 1 ? array_shift($queue) : $queue[0];

        return is_int($next)
            ? Http::response('error', $next)
            : Http::response((string) file_get_contents(base_path("tests/Fixtures/files/{$next}")), 200);
    });
}

/**
 * Message entrant de la conversation avec une pièce jointe `stored` dont les
 * octets (`tests/Fixtures/files/{fixture}`) sont sur le disque `attachments`
 * (le faux disque du test). Le type enregistré vient du contenu, comme en
 * production. Avec `message_id` dans les attributs, la pièce jointe s'attache à
 * ce message au lieu d'en créer un.
 *
 * @param  array<string, mixed>  $attributes  attributs de la pièce jointe, prioritaires
 */
function storedAttachment(Conversation $conversation, string $fixture, array $attributes = []): Attachment
{
    $bytes = (string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}"));
    $path = $attributes['storage_path'] ?? '2026/12/'.Str::uuid();
    $messageId = $attributes['message_id'] ?? Message::factory()->for($conversation)->ofType(MessageType::Document, null)->create()->id;

    Storage::disk('attachments')->put($path, $bytes);

    return AttachmentFactory::new()->stored($path)->create([
        'message_id' => $messageId,
        'original_name' => $fixture,
        'mime_type' => (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream',
        'size' => strlen($bytes),
        ...$attributes,
    ]);
}

/**
 * Exécute une fois le job de récupération d'une pièce jointe, avec les
 * interactions de file simulées : `assertReleased(n)` dit l'attente demandée.
 */
function runFetchJob(int $attachmentId): FetchTelegramAttachment
{
    $job = (new FetchTelegramAttachment($attachmentId))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

/**
 * Comptes qui téléchargent un fichier stocké de S-open (200) et ceux qui
 * reçoivent 404, selon R17 et Q47 §6 : l'intervenant ne voit pas la
 * conversation, et le message n'est lié à aucun ticket visible (Q60).
 */
dataset('attachment roles', [
    'admin' => ['admin', 200],
    'supervisor' => ['supervisor', 200],
    'agent' => ['agent', 200],
    'observer' => ['observer', 200],
    'intervenant' => ['intervenant', 404],
]);

/**
 * Fichier téléversé à partir de `tests/Fixtures/files/{fixture}`, sous le nom
 * `$as` (celui du navigateur, qui n'a aucun rôle dans le contrôle du type). Le
 * type annoncé est volontairement celui du nom, pour vérifier que seul le
 * contenu compte. `$padTo` complète par des `\0` après l'image : les octets
 * magiques et les dimensions ne changent pas.
 */
function uploadedFixture(string $fixture, ?string $as = null, int $padTo = 0): UploadedFile
{
    $bytes = (string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}"));

    if ($padTo > strlen($bytes)) {
        $bytes .= str_repeat("\0", $padTo - strlen($bytes));
    }

    $name = $as ?? $fixture;

    return new UploadedFile(tempFile($bytes), $name, MimeTypes::getDefault()->getMimeTypes(pathinfo($name, PATHINFO_EXTENSION))[0] ?? null, null, true);
}

/**
 * PNG réduit à sa signature et à son bloc IHDR : suffit à `finfo` et à
 * `getimagesize` pour lire le type et les dimensions.
 */
function pngOfSize(int $width, int $height): string
{
    $header = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header));
}

/**
 * Enregistre les envois de fichier (`sendPhoto`, `sendDocument`) au moment de
 * l'appel : le flux du fichier est fermé juste après, le corps multipart n'est
 * plus lisible ensuite. À appeler avant `fakeTelegram`. Chaque entrée porte la
 * méthode, les champs textuels (`chat_id`, `caption`…), le nom du fichier et le
 * corps brut.
 *
 * @return ArrayObject<int, array{method: string, fields: array<string, string>, filename: string|null, body: string}>
 */
function captureUploads(): ArrayObject
{
    $captured = new ArrayObject;

    Http::fake(function (Request $request) use ($captured) {
        if (preg_match('#/(sendPhoto|sendDocument)$#', $request->url(), $matches) !== 1) {
            return null;
        }

        $fields = [];
        $filename = null;

        foreach ($request->data() as $part) {
            if (! is_array($part)) {
                continue;
            }

            if (is_string($part['contents'] ?? null)) {
                $fields[(string) $part['name']] = $part['contents'];
            } else {
                $filename = $part['filename'] ?? null;
            }
        }

        $captured->append(['method' => $matches[1], 'fields' => $fields, 'filename' => $filename, 'body' => $request->body()]);

        return null;
    });

    return $captured;
}

/**
 * Crée un fichier temporaire de test contenant `$bytes` et retourne son chemin ;
 * sans argument, efface ceux du test en cours (appelé après chaque test).
 */
function tempFile(?string $bytes = null): string
{
    static $paths = [];

    if ($bytes === null) {
        foreach ($paths as $path) {
            @unlink($path);
        }
        $paths = [];

        return '';
    }

    $path = (string) tempnam(sys_get_temp_dir(), 'sav');
    file_put_contents($path, $bytes);

    return $paths[] = $path;
}

/**
 * Installe le diffuseur Reverb pour tester `POST /broadcasting/auth` : clé et
 * secret de test, aucun socket (l'autorisation signe localement). Les canaux
 * s'enregistrent sur le diffuseur courant au chargement de
 * `routes/channels.php` : on vide donc les diffuseurs avant de le recharger.
 * `phpunit.xml` garde `BROADCAST_CONNECTION=null` pour le reste de la suite.
 */
function useReverbBroadcaster(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test',
        'broadcasting.connections.reverb.options.host' => 'reverb',
        'broadcasting.connections.reverb.options.port' => 8080,
        'broadcasting.connections.reverb.options.scheme' => 'http',
    ]);

    Broadcast::forgetDrivers();
    require base_path('routes/channels.php');
}

/**
 * Demande l'autorisation d'un canal privé (`user.3`, sans le préfixe `private-`),
 * comme le fait Echo à l'abonnement.
 */
function authorizeChannel(string $channel): TestResponse
{
    return test()->postJson('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-'.$channel,
    ]);
}

/**
 * Comptes qui peuvent créer, modifier une fiche client et lier ou délier une
 * identité (302) et ceux qui ne le peuvent pas (403), selon R17 : permission
 * « Créer un client ou lier une identité Telegram ».
 */
dataset('customer manage roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Jeu de données « tickets » de la story 4.2 : équipes Support, Direction et
 * Logistique ; un compte par rôle (l'administrateur sans équipe ; superviseur,
 * agent « Hery R. », observateur et intervenant dans Support) ; « Mamy »
 * (superviseur) et un compte désactivé dans Direction.
 *
 * @return array{users: array<string, User>, teams: array<string, Team>}
 */
function ticketPerimeter(): array
{
    $support = Team::query()->create(['name' => 'Support']);
    $direction = Team::query()->create(['name' => 'Direction']);
    $logistique = Team::query()->create(['name' => 'Logistique']);

    $users = [
        'admin' => User::factory()->admin()->create(['name' => 'Admin Test']),
        'supervisor' => User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Sophie Superviseur']),
        'agent' => User::factory()->withRole(RoleName::Agent)->create(['name' => 'Hery R.']),
        'observer' => User::factory()->withRole(RoleName::Observer)->create(['name' => 'Olivia Observatrice']),
        'intervenant' => User::factory()->withRole(RoleName::Intervenant)->create(['name' => 'Ivan Intervenant']),
        'mamy' => User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Mamy']),
        'inactive' => User::factory()->withRole(RoleName::Agent)->inactive()->create(['name' => 'Ancien Agent']),
    ];

    foreach (['supervisor', 'agent', 'observer', 'intervenant'] as $name) {
        $support->members()->attach($users[$name]);
    }
    foreach (['mamy', 'inactive'] as $name) {
        $direction->members()->attach($users[$name]);
    }

    return [
        'users' => $users,
        'teams' => ['Support' => $support, 'Direction' => $direction, 'Logistique' => $logistique],
    ];
}

/**
 * Remet la séquence des numéros de ticket à 1. Une séquence PostgreSQL ignore
 * l'annulation de la transaction de test : à appeler avant chaque test qui
 * vérifie un numéro.
 */
function resetTicketNumbers(): void
{
    DB::select("select setval('ticket_number_seq', 1, false)");
}

/**
 * Comptes qui peuvent créer un ticket (302) et ceux qui ne le peuvent pas
 * (403), selon R17 : permission « Créer un ticket ».
 */
dataset('ticket create roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent gérer les tags (302) et ceux qui ne le peuvent pas (403),
 * selon R17 : permission « Gérer les tags ».
 */
dataset('tag manage roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 403],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent appliquer et retirer des tags (302) et ceux qui ne le
 * peuvent pas (403), selon R17 : permission « Appliquer des tags ».
 */
dataset('tag apply roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent gérer les réponses prédéfinies (302) et ceux qui ne le
 * peuvent pas (403), selon R17.
 */
dataset('canned response manage roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 403],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Crée une réponse prédéfinie sans passer par l'écran d'administration.
 */
function makeCannedResponse(User $author, string $title, string $content = 'Bonjour, nous revenons vers vous.'): CannedResponse
{
    return CannedResponse::query()->create(['title' => $title, 'content' => $content, 'created_by' => $author->id]);
}

/**
 * Prop `cannedResponses` d'une conversation, demandée comme à l'ouverture du
 * menu du composeur.
 *
 * @return list<array{id: int, title: string, content: string}>
 */
function cannedResponsesProp(Conversation $conversation): array
{
    return test()->get(route('conversations.show', $conversation), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'cannedResponses',
    ])->assertOk()->json('props.cannedResponses');
}

/**
 * Crée un tag sans passer par l'écran d'administration.
 */
function makeTag(string $name): Tag
{
    return Tag::query()->create(['name' => $name]);
}

/**
 * Applique un tag comme le menu « + Tag » : `$element` est le segment d'adresse.
 */
function addTag(string $element, int $id, mixed $tagId): TestResponse
{
    return test()->post(route('elements.tags.store', ['element' => $element, 'id' => $id]), ['tag_id' => $tagId]);
}

/**
 * Retire un tag d'un élément, comme le bouton « Retirer le tag ».
 */
function removeTag(string $element, int $id, int $tagId): TestResponse
{
    return test()->delete(route('elements.tags.destroy', ['element' => $element, 'id' => $id, 'tag' => $tagId]));
}

/**
 * Lignes de `taggables`, sous la forme « tag:type:élément ».
 *
 * @return list<string>
 */
function tagLinks(): array
{
    return array_values(DB::table('taggables')
        ->orderBy('taggable_type')
        ->orderBy('taggable_id')
        ->orderBy('tag_id')
        ->get()
        ->map(fn (object $link): string => "{$link->tag_id}:{$link->taggable_type}:{$link->taggable_id}")
        ->all());
}

/**
 * Comptes qui peuvent ajouter des messages à un ticket existant (302) et ceux
 * qui ne le peuvent pas (403), selon R17 : séparé de `ticket create roles`,
 * une ligne de la matrice peut changer seule.
 */
dataset('ticket attach roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent modifier un ticket (302) et ceux qui ne le peuvent pas
 * (403), selon R17 : permission « Modifier un ticket ».
 */
dataset('ticket update roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

/**
 * Comptes qui peuvent changer le statut d'un ticket (302) et ceux qui ne le
 * peuvent pas (403), selon R17 : l'intervenant le peut, l'observateur non.
 */
dataset('ticket status roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'intervenant' => ['intervenant', 302],
    'observer' => ['observer', 403],
]);

/**
 * Comptes qui peuvent commenter un ticket (302) et ceux qui ne le peuvent pas
 * (403), selon R17 : permission « Commenter un ticket », l'intervenant le
 * peut, l'observateur non.
 */
dataset('ticket comment roles', [
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 302],
    'intervenant' => ['intervenant', 302],
    'observer' => ['observer', 403],
]);

/**
 * Poste un commentaire interne sur un ticket, comme le composeur.
 *
 * @param  array<string, mixed>  $data
 */
function storeTicketComment(Ticket $ticket, array $data = ['body' => 'Client rappelé']): TestResponse
{
    return test()->post(route('tickets.comments.store', $ticket), $data);
}

/**
 * Ticket « T » de la story 4.4, créé par l'agent par l'action de création :
 * équipe Support, priorité normale, échéance 2026-12-20, sans client. Les
 * valeurs se changent par `$overrides` (`due_at`, `priority`, `status`,
 * `title`, `description`, `customer`, `team`, `by`).
 *
 * @param  array<string, mixed>  $data  résultat de `ticketPerimeter()`
 * @param  array<string, mixed>  $overrides
 */
function createEditableTicket(array $data, array $overrides = []): Ticket
{
    return app(CreateTicket::class)->handle(
        $overrides['by'] ?? $data['users']['agent'],
        [
            'title' => $overrides['title'] ?? 'Compte pub suspendu',
            'description' => $overrides['description'] ?? null,
            'status' => $overrides['status'] ?? TicketStatus::New,
            'priority' => $overrides['priority'] ?? TicketPriority::Normal,
            'due_at' => array_key_exists('due_at', $overrides) ? $overrides['due_at'] : '2026-12-20',
        ],
        $overrides['team'] ?? $data['teams']['Support'],
        null,
        $overrides['customer'] ?? null,
    );
}

/**
 * Formulaire complet « Modifier » : le ticket T inchangé, sauf `$overrides`.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function editPayload(array $overrides = []): array
{
    return [
        'title' => 'Compte pub suspendu',
        'description' => '',
        'priority' => 'normal',
        'due_at' => '2026-12-20',
        'customer_id' => null,
        ...$overrides,
    ];
}

/**
 * Jeu de données « tickets depuis des messages » de la story 4.3, par-dessus
 * `ticketPerimeter()`. Le bot a Support pour équipe par défaut.
 *
 * - G : groupe de Support, dans l'ordre : `m1` et `m2` entrants de « Lova »
 *   (liée à la fiche « Boutique Analakely »), `r1` réponse de l'agent envoyée,
 *   `n1` note interne, `m3` « relance » de Lova, `m4` entrant de « Rado » (sans fiche) ;
 * - O : autre conversation de Support, un message entrant `o1` ;
 * - L : conversation de Logistique, un message entrant `l1`.
 *
 * @return array{
 *     users: array<string, User>,
 *     teams: array<string, Team>,
 *     conversations: array<string, Conversation>,
 *     messages: array<string, Message>,
 *     customers: array<string, Customer>
 * }
 */
function ticketConversation(): array
{
    $data = ticketPerimeter();
    $support = $data['teams']['Support'];

    $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
    $conversation = function (string $kind, Team $team) use ($bot): Conversation {
        $chat = TelegramChatFactory::new()->{$kind}()->create(['telegram_bot_id' => $bot->id]);

        return ConversationFactory::new()->forChat($chat)->state(['team_id' => $team->id])->create();
    };

    $g = $conversation('group', $support);
    $o = $conversation('group', $support);
    $l = $conversation('group', $data['teams']['Logistique']);

    $lova = TelegramParticipantFactory::new()->create(['first_name' => 'Lova', 'last_name' => '']);
    $rado = TelegramParticipantFactory::new()->create(['first_name' => 'Rado', 'last_name' => '']);
    $boutique = CustomerFactory::new()->create(['name' => 'Boutique Analakely']);
    $lova->customers()->attach($boutique->id);

    $at = fn (int $minute): CarbonImmutable => CarbonImmutable::parse('2026-12-18 08:00:00', 'UTC')->addMinutes($minute);
    $message = fn (Conversation $c, MessageFactory $factory, int $minute, string $content): Message => $factory
        ->state(['conversation_id' => $c->id, 'content' => $content, 'telegram_date' => $at($minute), 'created_at' => $at($minute)])
        ->create();

    $incoming = fn (TelegramParticipant $from): MessageFactory => MessageFactory::new()->incoming()->state(['sender_participant_id' => $from->id]);

    $messages = [
        'm1' => $message($g, $incoming($lova), 1, 'Mon compte pub est suspendu'),
        'm2' => $message($g, $incoming($lova), 2, 'Voici la capture'),
        'r1' => $message($g, MessageFactory::new()->outgoing($data['users']['agent']), 3, 'Nous regardons cela'),
        'n1' => $message($g, MessageFactory::new()->internal($data['users']['agent']), 4, 'Note interne confidentielle'),
        'm3' => $message($g, $incoming($lova), 5, 'Une relance'),
        'm4' => $message($g, $incoming($rado), 6, 'Moi aussi'),
        'o1' => $message($o, $incoming($lova), 7, 'Autre conversation'),
        'l1' => $message($l, $incoming($lova), 8, 'Logistique'),
    ];

    // Une note n'a pas de date Telegram : sa date d'enregistrement ordonne le fil.
    $messages['n1']->forceFill(['telegram_date' => null])->save();

    return [
        ...$data,
        'conversations' => ['G' => $g, 'O' => $o, 'L' => $l],
        'messages' => $messages,
        'customers' => ['boutique' => $boutique],
    ];
}

/**
 * Crée un ticket depuis des messages de la conversation, comme la barre de
 * sélection ; les valeurs par défaut sont valides (`m1` et `m2` de G).
 *
 * @param  array<string, mixed>  $data  résultat de `ticketConversation()`
 * @param  array<string, mixed>  $overrides
 */
function storeConversationTicket(array $data, Conversation $conversation, array $overrides = []): TestResponse
{
    return test()->post(route('conversations.tickets.store', $conversation), [
        'title' => 'Compte pub suspendu',
        'team_id' => $data['teams']['Support']->id,
        'message_ids' => [$data['messages']['m1']->id, $data['messages']['m2']->id],
        ...$overrides,
    ]);
}

/**
 * Ajoute des messages à un ticket existant de la conversation.
 *
 * @param  array<int, mixed>  $messageIds
 */
function attachTicketMessages(Conversation $conversation, Ticket $ticket, array $messageIds): TestResponse
{
    return test()->post(route('conversations.tickets.messages.store', [$conversation, $ticket]), ['message_ids' => $messageIds]);
}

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

/**
 * Jeu de données « intervenant » de la story 4.7, par-dessus
 * `ticketConversation()` (le disque `attachments` doit être simulé) :
 *
 * - T : ticket de Support affecté à l'intervenant, conversation G, lié à `m1`
 *   et `m2` ; `m2` cite `m3`, non lié, et porte `pixel.png` ; `m3` porte
 *   `facture.pdf` ;
 * - X : ticket de Direction demandé par l'administrateur, conversation G, lié à
 *   `m4`, qui porte `notes.txt`.
 *
 * @return array{
 *     users: array<string, User>,
 *     teams: array<string, Team>,
 *     conversations: array<string, Conversation>,
 *     messages: array<string, Message>,
 *     customers: array<string, Customer>,
 *     tickets: array<string, Ticket>,
 *     attachments: array<string, Attachment>
 * }
 */
function intervenantTicket(): array
{
    $data = ticketConversation();
    ['users' => $users, 'teams' => $teams, 'conversations' => ['G' => $g], 'messages' => $m] = $data;

    $m['m2']->forceFill(['reply_to_message_id' => $m['m3']->id])->save();

    $attachments = [
        'm2' => storedAttachment($g, 'pixel.png', ['message_id' => $m['m2']->id]),
        'm3' => storedAttachment($g, 'facture.pdf', ['message_id' => $m['m3']->id]),
        'm4' => storedAttachment($g, 'notes.txt', ['message_id' => $m['m4']->id]),
    ];

    $tickets = [
        'T' => TicketFactory::new()->inTeam($teams['Support'])->assignedTo($users['intervenant'])->createdBy($users['admin'])->forConversation($g)->create(),
        'X' => TicketFactory::new()->inTeam($teams['Direction'])->createdBy($users['admin'])->forConversation($g)->create(),
    ];

    linkTicketMessages($tickets['T'], [$m['m1'], $m['m2']]);
    linkTicketMessages($tickets['X'], [$m['m4']]);

    return [...$data, 'tickets' => $tickets, 'attachments' => $attachments];
}

/**
 * Lie des messages à un ticket en base, sans passer par les règles de
 * `TicketMessageLinks` : un test peut ainsi lier ce que l'application refuse.
 *
 * @param  list<Message>  $messages
 */
function linkTicketMessages(Ticket $ticket, array $messages): void
{
    DB::table('ticket_messages')->insert(array_map(
        fn (Message $message): array => ['ticket_id' => $ticket->id, 'message_id' => $message->id],
        $messages,
    ));
}

/**
 * Jeu de données « affectation » de la story 5.1 : `conversationPerimeter()`
 * avec Lova (agent, Logistique), Fanja (agent, Support), Ancien Agent (agent
 * désactivé, Support) et Lina (superviseur, Support et Logistique). `C` est
 * dans Support, affectée à Hery R. avec sa ligne ouverte ; `F` est `S-open`
 * (Support, libre) ; `N` est `N-none` (sans équipe).
 *
 * @return array{
 *     users: array<string, User>,
 *     teams: array<string, Team>,
 *     conversations: array<string, Conversation>
 * }
 */
function assignmentPerimeter(): array
{
    $data = conversationPerimeter();
    $support = $data['teams']['Support'];
    $logistique = $data['teams']['Logistique'];

    $data['users'] += [
        'lova' => User::factory()->withRole(RoleName::Agent)->create(['name' => 'Lova']),
        'fanja' => User::factory()->withRole(RoleName::Agent)->create(['name' => 'Fanja']),
        'ancien' => User::factory()->withRole(RoleName::Agent)->inactive()->create(['name' => 'Ancien Agent']),
        'lina' => User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Lina']),
    ];

    $logistique->members()->attach([$data['users']['lova']->id, $data['users']['lina']->id]);
    $support->members()->attach([$data['users']['fanja']->id, $data['users']['ancien']->id, $data['users']['lina']->id]);

    $chat = TelegramChatFactory::new()->private()->create([
        'telegram_bot_id' => $data['conversations']['S-open']->chat->telegram_bot_id,
    ]);
    $assigned = ConversationFactory::new()->forChat($chat)->inTeam($support)->assignedTo($data['users']['agent'])->create();
    ConversationAssignment::query()->create([
        'conversation_id' => $assigned->id,
        'team_id' => $support->id,
        'user_id' => $data['users']['agent']->id,
        'assigned_by' => $data['users']['supervisor']->id,
        'assigned_at' => now()->subHour(),
    ]);

    $data['conversations'] += [
        'C' => $assigned,
        'F' => $data['conversations']['S-open'],
        'N' => $data['conversations']['N-none'],
    ];

    return $data;
}

/**
 * Demande « Affecter » pour une conversation, comme le dialogue.
 *
 * @param  array<string, mixed>  $data
 */
function putAssignment(Conversation $conversation, array $data): TestResponse
{
    return test()->put(route('conversations.assignment.update', $conversation), $data);
}

/**
 * Demande « M'affecter » pour une conversation.
 */
function takeConversation(Conversation $conversation): TestResponse
{
    return test()->post(route('conversations.assignment.self', $conversation));
}

/**
 * Lignes d'affectation d'une conversation, dans l'ordre d'écriture.
 *
 * @return EloquentCollection<int, ConversationAssignment>
 */
function assignmentLines(Conversation $conversation): EloquentCollection
{
    return ConversationAssignment::query()->where('conversation_id', $conversation->id)->orderBy('id')->get();
}

/**
 * Jeu de données « affectation des tickets » de la story 5.2 :
 * `assignmentPerimeter()` plus des tickets créés par l'administrateur, chacun
 * avec sa ligne ouverte. `T` est dans Support, affecté à Hery R. ; `F` est dans
 * Support, libre ; `D` est dans Logistique, libre, demandé par Sophie.
 *
 * @return array{
 *     users: array<string, User>,
 *     teams: array<string, Team>,
 *     conversations: array<string, Conversation>,
 *     tickets: array<string, Ticket>
 * }
 */
function assignmentTickets(): array
{
    $data = assignmentPerimeter();
    ['users' => $users, 'teams' => $teams] = $data;

    $data['tickets'] = [
        'T' => openTicket($users['admin'], $teams['Support'], $users['agent']),
        'F' => openTicket($users['admin'], $teams['Support']),
        'D' => openTicket($users['supervisor'], $teams['Logistique'], null, $users['admin']),
    ];

    return $data;
}

/**
 * Ticket de test avec sa ligne d'affectation ouverte, comme après la création.
 */
function openTicket(User $requester, Team $team, ?User $assignee = null, ?User $by = null): Ticket
{
    $ticket = TicketFactory::new()->inTeam($team)->createdBy($requester)
        ->state(['assigned_user_id' => $assignee?->id])->create();

    TicketAssignment::query()->create([
        'ticket_id' => $ticket->id,
        'team_id' => $team->id,
        'user_id' => $assignee?->id,
        'assigned_by' => ($by ?? $requester)->id,
        'assigned_at' => now()->subHour(),
    ]);

    return $ticket;
}

/**
 * Demande « Affecter » pour un ticket, comme le dialogue.
 *
 * @param  array<string, mixed>  $data
 */
function putTicketAssignment(Ticket $ticket, array $data): TestResponse
{
    return test()->put(route('tickets.assignment.update', $ticket), $data);
}

/**
 * Demande « M'affecter » pour un ticket.
 */
function takeTicket(Ticket $ticket): TestResponse
{
    return test()->post(route('tickets.assignment.self', $ticket));
}

/**
 * Lignes d'affectation d'un ticket, dans l'ordre d'écriture.
 *
 * @return EloquentCollection<int, TicketAssignment>
 */
function ticketAssignmentLines(Ticket $ticket): EloquentCollection
{
    return TicketAssignment::query()->where('ticket_id', $ticket->id)->orderBy('id')->get();
}

/**
 * Pour un test à deux connexions : `RefreshDatabase` cache à une seconde
 * connexion les données de la première. `$test` reçoit la seconde connexion et
 * une fonction qui valide des données de départ par elle ; les `$tables`
 * (enfants d'abord ; les rôles viennent des migrations et restent) sont ensuite
 * vidées à la main, et il n'y doit rien rester.
 *
 * @param  list<string>  $tables
 * @param  Closure(Connection, Closure): void  $test
 */
function withCommittedFixtures(array $tables, Closure $test): void
{
    $default = DB::getDefaultConnection();
    config(['database.connections.pgsql_concurrent' => config('database.connections.pgsql')]);
    $other = DB::connection('pgsql_concurrent');
    $left = null;

    $commit = function (Closure $fixtures) use ($default): mixed {
        DB::setDefaultConnection('pgsql_concurrent');

        try {
            return $fixtures();
        } finally {
            DB::setDefaultConnection($default);
        }
    };

    try {
        $test($other, $commit);
    } finally {
        DB::setDefaultConnection($default);

        try {
            // Les deux transactions rendent leurs verrous avant l'effacement.
            if ($other->transactionLevel() > 0) {
                $other->rollBack(0);
            }
            DB::rollBack(0);

            foreach ($tables as $table) {
                $other->table($table)->delete();
            }

            $left = array_sum(array_map(fn (string $table): int => $other->table($table)->count(), $tables));
        } finally {
            DB::purge('pgsql_concurrent');

            // `RefreshDatabase` attend une transaction ouverte en fin de test.
            DB::beginTransaction();
        }
    }

    expect($left)->toBe(0);
}

/**
 * Types des notifications d'un compte, dans l'ordre de création (story 5.3).
 *
 * @return list<string>
 */
function notificationTypes(User $user): array
{
    return array_values(Notification::query()->where('user_id', $user->id)->orderBy('id')->pluck('type')->all());
}

/**
 * Tout ce que l'application journalise à partir de maintenant.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function captureLogs(): ArrayObject
{
    $logged = new ArrayObject;

    Event::listen(MessageLogged::class, fn (MessageLogged $log) => $logged->append($log));

    return $logged;
}

/**
 * Rechargement partiel d'une page, comme à l'ouverture de la cloche.
 */
function reloadBell(string $url, string $component): TestResponse
{
    return test()->get($url, [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => 'notificationBell,navigation',
    ]);
}

/**
 * Entrée `mentions` comme le navigateur l'envoie (story 5.5) : la place de
 * `@{nom}` dans le texte enregistré, en unités UTF-16.
 *
 * @return array{user_id: int, offset: int, length: int}
 */
function mentionEntry(User $user, string $text, ?string $name = null): array
{
    $units = fn (string $value): int => intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
    $token = '@'.($name ?? $user->name);
    $before = explode($token, $text, 2);

    expect($before)->toHaveCount(2, "{$token} absent du texte");

    return ['user_id' => $user->id, 'offset' => $units($before[0]), 'length' => $units($token)];
}

/**
 * Mentions en base, dans l'ordre d'écriture : compte, position, longueur.
 *
 * @return list<array{0: int, 1: int, 2: int}>
 */
function storedMentions(): array
{
    return array_values(DB::table('message_mentions')->orderBy('id')->get()
        ->map(fn (object $row): array => [(int) $row->mentioned_user_id, (int) $row->offset, (int) $row->length])
        ->all());
}

/**
 * Prop `mentionables` d'une conversation ou d'un ticket, demandée comme à
 * l'ouverture du menu « @ ».
 *
 * @return list<array{id: int, name: string, detail: string|null}>
 */
function mentionablesProp(Conversation|Ticket $element): array
{
    [$url, $component] = $element instanceof Ticket
        ? [route('tickets.show', $element), 'tickets/Show']
        : [route('conversations.show', $element), 'conversations/Index'];

    return test()->get($url, [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => 'mentionables',
    ])->assertOk()->json('props.mentionables');
}

/**
 * Noms proposés par le menu « @ », dans l'ordre.
 *
 * @return list<string>
 */
function mentionableNames(Conversation|Ticket $element): array
{
    return array_column(mentionablesProp($element), 'name');
}

/**
 * Groupe « G » de la story 5.6 (-1001234, sujet 12 avec `$forum`), dans
 * l'équipe Support : Lova (`lova_tana`), Andry (sans nom d'utilisateur), Zo
 * (parti) et le bot. Hery R., agent de Support, y répond.
 *
 * @return array{conversation: Conversation, agent: User, lova: TelegramParticipant, andry: TelegramParticipant, zo: TelegramParticipant, bot: TelegramParticipant}
 */
function mentionGroup(bool $forum = false): array
{
    $support = Team::query()->create(['name' => 'Support']);
    $agent = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Hery R.']);
    $support->members()->attach($agent);

    $bot = TelegramBot::factory()->create(['token_encrypted' => '7100000001:TEST-outbound-secret-token']);
    $chat = TelegramChatFactory::new()->{$forum ? 'forum' : 'group'}()
        ->create(['telegram_bot_id' => $bot->id, 'telegram_chat_id' => -1001234]);
    $factory = ConversationFactory::new()->forChat($chat)->state(['team_id' => $support->id]);
    $conversation = ($forum ? $factory->topic(12, 'Sujet de test') : $factory)->create();

    return [
        'conversation' => $conversation,
        'agent' => $agent,
        'lova' => addGroupMember($conversation, ['first_name' => 'Lova', 'username' => 'lova_tana', 'telegram_user_id' => 810001]),
        'andry' => addGroupMember($conversation, ['first_name' => 'Andry', 'telegram_user_id' => 810002]),
        'zo' => addGroupMember($conversation, ['first_name' => 'Zo', 'telegram_user_id' => 810003], left: true),
        'bot' => addGroupMember($conversation, ['first_name' => 'SAV Bot', 'username' => 'sav_bot', 'is_bot' => true, 'telegram_user_id' => 810004]),
    ];
}

/**
 * Participant ajouté au chat d'une conversation ; sans nom de famille ni nom
 * d'utilisateur sauf indication.
 *
 * @param  array<string, mixed>  $attributes
 */
function addGroupMember(Conversation $conversation, array $attributes = [], bool $left = false): TelegramParticipant
{
    $participant = TelegramParticipantFactory::new()->create(['last_name' => null, ...$attributes]);
    $member = TelegramChatMemberFactory::new();

    ($left ? $member->left() : $member)->create([
        'telegram_chat_id' => $conversation->telegram_chat_id,
        'telegram_participant_id' => $participant->id,
    ]);

    return $participant;
}

/**
 * Entrée `mentions` d'une réponse, comme le navigateur l'envoie (story 5.6) : la
 * place de `$token` dans le texte enregistré, en unités UTF-16.
 *
 * @return array{participant_id: int, offset: int, length: int}
 */
function participantEntry(TelegramParticipant $participant, string $text, string $token): array
{
    $units = fn (string $value): int => intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
    $before = explode($token, $text, 2);

    expect($before)->toHaveCount(2, "{$token} absent du texte");

    return ['participant_id' => $participant->id, 'offset' => $units($before[0]), 'length' => $units($token)];
}

/**
 * Mentions Telegram en base, dans l'ordre d'écriture : identifiant Telegram,
 * position, longueur.
 *
 * @return list<array{0: int, 1: int, 2: int}>
 */
function storedParticipantMentions(): array
{
    return array_values(DB::table('message_mentions')->where('mention_type', 'telegram')->orderBy('id')->get()
        ->map(fn (object $row): array => [(int) $row->mentioned_telegram_user_id, (int) $row->offset, (int) $row->length])
        ->all());
}

/**
 * Prop `groupMembers` d'une conversation, demandée comme à l'ouverture du menu
 * « @ » d'une réponse.
 *
 * @return list<array{id: int, name: string, token: string, detail: string}>
 */
function groupMembersProp(Conversation $conversation): array
{
    return test()->get(route('conversations.show', $conversation), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'groupMembers',
    ])->assertOk()->json('props.groupMembers');
}
