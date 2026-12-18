<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Enums\BotStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

const BOT_TOKEN_A = '7000000001:AAA-test-token-A';
const BOT_TOKEN_A2 = '7000000001:BBB-test-token-A2';
const BOT_TOKEN_B = '7000000002:CCC-test-token-B';
const BOT_BASE_URL = 'https://sav.example.test';

beforeEach(function () {
    config(['sav.telegram.webhook_base_url' => BOT_BASE_URL]);
    $this->admin = actingAsRole(RoleName::Admin);
    $this->support = Team::query()->create(['name' => 'Support']);
    $this->logistics = Team::query()->create(['name' => 'Logistique']);
});

/**
 * Requêtes envoyées à une méthode de la Bot API.
 *
 * @return Collection<int, Request>
 */
function telegramRequests(string $method): Collection
{
    return collect(Http::recorded())
        ->map(fn (array $pair): Request => $pair[0])
        ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/'.$method))
        ->values();
}

/**
 * Journaux écrits pendant le test.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function botLogs(): ArrayObject
{
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logs): void {
        $logs->append($event);
    });

    return $logs;
}

function expectNoLeak(ArrayObject $logs, string ...$secrets): void
{
    foreach ($logs as $log) {
        $text = $log->message.json_encode($log->context);
        expect($text)->not->toContain('api.telegram.org');
        foreach ($secrets as $secret) {
            expect($text)->not->toContain($secret);
        }
    }
}

function addBot(string $name = 'Lantiban SAV', string $token = BOT_TOKEN_A, ?int $teamId = null): TestResponse
{
    return test()->post(route('admin.bots.store'), [
        'name' => $name,
        'token' => $token,
        'default_team_id' => $teamId ?? test()->support->id,
    ]);
}

function fakeHealthyTelegram(): void
{
    fakeTelegram([
        'getMe' => 'getMe.ok',
        'setWebhook' => 'setWebhook.ok',
        'getWebhookInfo' => 'getWebhookInfo.ok',
    ]);
}

// --- Ajout (E02-REQ-01) ---------------------------------------------------

it('adds a bot with the identity returned by Telegram', function () {
    fakeHealthyTelegram();

    addBot()
        ->assertRedirect(route('admin.bots.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Bot ajouté.']);

    $bot = TelegramBot::query()->sole();

    expect($bot->name)->toBe('Lantiban SAV')
        ->and($bot->telegram_bot_id)->toBe(7000000001)
        ->and($bot->username)->toBe('LantibanSAV_bot')
        ->and($bot->default_team_id)->toBe($this->support->id)
        ->and($bot->token())->toBe(BOT_TOKEN_A)
        ->and($bot->token_registered_at)->not->toBeNull()
        ->and($bot->status)->toBe(BotStatus::Connected)
        ->and($bot->status_checked_at)->not->toBeNull();
});

it('registers several bots, each with its own default team', function () {
    fakeTelegram([
        'getMe' => ['getMe.ok', 'getMe.ok', 'getMe.other_bot'],
        'setWebhook' => 'setWebhook.ok',
        'getWebhookInfo' => 'getWebhookInfo.ok',
    ]);

    addBot('Lantiban SAV', BOT_TOKEN_A, $this->support->id)->assertSessionHasNoErrors();
    addBot('Lantiban Pro', BOT_TOKEN_B, $this->logistics->id)->assertSessionHasNoErrors();

    $bots = TelegramBot::query()->orderBy('id')->get();

    expect($bots)->toHaveCount(2)
        ->and($bots->pluck('default_team_id')->all())->toBe([$this->support->id, $this->logistics->id])
        ->and($bots->pluck('username')->all())->toBe(['LantibanSAV_bot', 'LantibanPro_bot']);
});

it('refuses a missing field or an unknown team without calling Telegram', function (array $body, string $field, string $message) {
    fakeHealthyTelegram();

    $this->post(route('admin.bots.store'), $body + [
        'name' => 'Lantiban SAV',
        'token' => BOT_TOKEN_A,
        'default_team_id' => $this->support->id,
    ])->assertSessionHasErrors([$field => $message]);

    Http::assertNothingSent();
    expect(TelegramBot::query()->count())->toBe(0);
})->with([
    'name' => [['name' => ''], 'name', 'Le nom d\'affichage est obligatoire.'],
    'token' => [['token' => ''], 'token', 'Le token est obligatoire.'],
    'team' => [['default_team_id' => ''], 'default_team_id', 'L\'équipe par défaut est obligatoire.'],
    'unknown team' => [['default_team_id' => 99999999], 'default_team_id', 'L\'équipe par défaut est obligatoire.'],
    'malformed token' => [['token' => 'not-a-token'], 'token', 'Format de token invalide.'],
]);

it('refuses a token rejected by Telegram and creates nothing', function () {
    fakeTelegram(['getMe' => 'getMe.unauthorized']);

    addBot()->assertSessionHasErrors(['token' => 'Token refusé par Telegram']);

    expect(TelegramBot::query()->count())->toBe(0);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook'));
});

it('refuses the add when Telegram cannot be reached, without leaking the token', function (string $mode) {
    $logs = botLogs();
    $mode === 'connection'
        ? Http::fake(['*' => Http::failedConnection()])
        : fakeTelegram(['getMe' => 'getMe.server_error']);

    addBot()->assertSessionHasErrors(['token' => 'Telegram n\'a pas pu être joint. Réessayez.']);

    expect(TelegramBot::query()->count())->toBe(0)
        ->and(collect($logs)->contains(fn (MessageLogged $log) => $log->level === 'warning'))->toBeTrue();
    expectNoLeak($logs, BOT_TOKEN_A);
})->with(['connection error' => 'connection', 'server error' => 'server']);

it('refuses a bot that is already registered', function () {
    fakeHealthyTelegram();
    addBot()->assertSessionHasNoErrors();

    addBot('Doublon', BOT_TOKEN_A2)->assertSessionHasErrors(['token' => 'Ce bot est déjà enregistré.']);

    expect(TelegramBot::query()->count())->toBe(1);
});

it('gives the same message when a concurrent insert wins the unique key', function () {
    fakeHealthyTelegram();
    $competitorInserted = false;
    // Le concurrent s'inscrit juste après la vérification d'existence, avant notre insertion.
    DB::listen(function ($query) use (&$competitorInserted): void {
        if ($competitorInserted || ! str_starts_with($query->sql, 'select exists') || ! str_contains($query->sql, 'telegram_bots')) {
            return;
        }

        $competitorInserted = true;
        DB::table('telegram_bots')->insert([
            'name' => 'Concurrent',
            'telegram_bot_id' => 7000000001,
            'token_encrypted' => 'x',
            'default_team_id' => $this->support->id,
            'status' => 'webhook_not_configured',
        ]);
    });

    addBot()->assertSessionHasErrors(['token' => 'Ce bot est déjà enregistré.']);

    expect($competitorInserted)->toBeTrue()
        ->and(TelegramBot::query()->count())->toBe(1)
        ->and(TelegramBot::query()->sole()->name)->toBe('Concurrent');
    expect(telegramRequests('setWebhook'))->toHaveCount(0);
});

// --- Webhook (E02-REQ-06) -------------------------------------------------

it('declares the bot webhook with a new random secret at every add and replace', function () {
    fakeHealthyTelegram();
    addBot()->assertSessionHasNoErrors();
    $bot = TelegramBot::query()->sole();

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_A2])->assertSessionHasNoErrors();

    $calls = telegramRequests('setWebhook');
    $secrets = $calls->map(fn (Request $request) => $request['secret_token']);

    expect($calls)->toHaveCount(2)
        ->and($calls->every(fn (Request $request) => $request['allowed_updates'] === TelegramClient::ALLOWED_UPDATES))->toBeTrue()
        ->and($calls->map(fn (Request $request) => $request['url'])->unique()->all())
        ->toBe([BOT_BASE_URL.'/webhooks/telegram/'.$bot->id])
        ->and($secrets->every(fn (string $secret) => strlen($secret) === 64 && preg_match('/^[A-Za-z0-9_-]+$/', $secret) === 1))->toBeTrue()
        ->and($secrets->unique())->toHaveCount(2)
        ->and($bot->refresh()->webhook_secret)->toBe($secrets->last());
});

it('saves the bot as « Webhook non configuré » when Telegram refuses the webhook', function () {
    $logs = botLogs();
    fakeTelegram([
        'getMe' => 'getMe.ok',
        'setWebhook' => 'setWebhook.https_required',
        'getWebhookInfo' => 'getWebhookInfo.not_set',
    ]);

    addBot()->assertSessionHasNoErrors();

    $bot = TelegramBot::query()->sole();
    expect($bot->status)->toBe(BotStatus::WebhookNotConfigured)
        ->and($bot->webhook_secret)->toBeNull()
        ->and(collect($logs)->contains(fn (MessageLogged $log) => $log->level === 'warning'))->toBeTrue();
    expectNoLeak($logs, BOT_TOKEN_A, BOT_BASE_URL);
});

// --- Modification (E02-REQ-04) --------------------------------------------

it('renames a bot and changes its default team without calling Telegram', function () {
    $bot = TelegramBot::factory()->create(['default_team_id' => $this->support->id]);

    $this->put(route('admin.bots.update', $bot), ['name' => 'SAV Lantiban', 'default_team_id' => $this->logistics->id])
        ->assertRedirect(route('admin.bots.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Bot enregistré.']);

    expect($bot->refresh()->name)->toBe('SAV Lantiban')
        ->and($bot->default_team_id)->toBe($this->logistics->id);
    Http::assertNothingSent();
});

it('requires a name and a team to edit a bot', function () {
    $bot = TelegramBot::factory()->create(['name' => 'Avant']);

    $this->put(route('admin.bots.update', $bot), ['name' => '', 'default_team_id' => ''])
        ->assertSessionHasErrors([
            'name' => 'Le nom d\'affichage est obligatoire.',
            'default_team_id' => 'L\'équipe par défaut est obligatoire.',
        ]);

    expect($bot->refresh()->name)->toBe('Avant');
});

it('replaces the token with one accepted for the same bot', function () {
    $bot = TelegramBot::factory()->create([
        'telegram_bot_id' => 7000000001,
        'token_registered_at' => '2026-01-01 08:00:00',
    ]);
    fakeHealthyTelegram();

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_A2])
        ->assertRedirect(route('admin.bots.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Token remplacé.']);

    $bot->refresh();
    expect($bot->token())->toBe(BOT_TOKEN_A2)
        ->and($bot->token_registered_at->greaterThan('2026-06-01'))->toBeTrue()
        ->and($bot->webhook_secret)->not->toBeNull()
        ->and(telegramRequests('setWebhook'))->toHaveCount(1);
});

it('keeps the old token, secret and date when the new token is refused', function () {
    $bot = TelegramBot::factory()->create([
        'telegram_bot_id' => 7000000001,
        'webhook_secret' => 'old-secret',
        'token_registered_at' => '2026-01-01 08:00:00',
    ]);
    $oldToken = $bot->token();
    fakeTelegram(['getMe' => 'getMe.unauthorized']);

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_A2])
        ->assertSessionHasErrors(['token' => 'Token refusé par Telegram']);

    $bot->refresh();
    expect($bot->token())->toBe($oldToken)
        ->and($bot->webhook_secret)->toBe('old-secret')
        ->and($bot->token_registered_at->toDateString())->toBe('2026-01-01');
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook'));
});

it('refuses the token of another Telegram bot', function () {
    $bot = TelegramBot::factory()->create([
        'telegram_bot_id' => 7000000001,
        'username' => 'LantibanSAV_bot',
        'webhook_secret' => 'old-secret',
        'token_registered_at' => '2026-01-01 08:00:00',
    ]);
    $oldToken = $bot->token();
    fakeTelegram(['getMe' => 'getMe.other_bot']);

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_B])
        ->assertSessionHasErrors(['token' => 'Ce token appartient à un autre bot Telegram.']);

    $bot->refresh();
    expect($bot->token())->toBe($oldToken)
        ->and($bot->webhook_secret)->toBe('old-secret')
        ->and($bot->username)->toBe('LantibanSAV_bot')
        ->and($bot->token_registered_at->toDateString())->toBe('2026-01-01')
        ->and(telegramRequests('setWebhook'))->toHaveCount(0);
});

it('keeps the previous webhook secret when Telegram refuses the webhook during a token replace', function () {
    $bot = TelegramBot::factory()->create([
        'telegram_bot_id' => 7000000001,
        'webhook_secret' => 'old-secret',
        'status' => BotStatus::Connected,
    ]);
    fakeTelegram([
        'getMe' => 'getMe.ok',
        'setWebhook' => 'setWebhook.https_required',
        'getWebhookInfo' => 'getWebhookInfo.not_set',
    ]);

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_A2])->assertSessionHasNoErrors();

    $bot->refresh();
    expect($bot->token())->toBe(BOT_TOKEN_A2)
        ->and($bot->webhook_secret)->toBe('old-secret')
        ->and($bot->status)->toBe(BotStatus::WebhookNotConfigured);
});

it('shows « Webhook non configuré » when the check cannot reach Telegram after a token replace', function () {
    $bot = TelegramBot::factory()->create([
        'telegram_bot_id' => 7000000001,
        'webhook_secret' => 'old-secret',
        'status' => BotStatus::TokenRejected,
    ]);
    $logs = botLogs();
    // `getMe` répond, tout le reste échoue par une erreur de connexion.
    Http::fake(fn (Request $request) => str_ends_with($request->url(), '/getMe')
        ? Http::response(telegramFixture('getMe.ok'))
        : Http::failedConnection()($request));

    $this->put(route('admin.bots.token.update', $bot), ['token' => BOT_TOKEN_A2])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Token remplacé.']);

    $bot->refresh();
    expect($bot->token())->toBe(BOT_TOKEN_A2)
        ->and($bot->status)->toBe(BotStatus::WebhookNotConfigured)
        ->and($bot->webhook_secret)->toBe('old-secret');
    expectNoLeak($logs, BOT_TOKEN_A2);
});

it('accepts the same token again to declare the webhook', function () {
    $bot = TelegramBot::factory()->create(['telegram_bot_id' => 7000000001]);
    fakeHealthyTelegram();

    $this->put(route('admin.bots.token.update', $bot), ['token' => $bot->token()])->assertSessionHasNoErrors();

    expect($bot->refresh()->webhook_secret)->not->toBeNull()
        ->and($bot->status)->toBe(BotStatus::Connected);
});

// --- Vérifier la connexion (E02-REQ-07) -----------------------------------

it('stores the result of a connection check', function (string $getMe, string $webhookInfo, ?string $infoUrl, BotStatus $expected, bool $callsWebhookInfo) {
    $bot = TelegramBot::factory()->create(['status' => BotStatus::WebhookNotConfigured]);
    fakeTelegram(['getMe' => $getMe, 'getWebhookInfo' => $webhookInfo], $infoUrl ?? $bot->webhookUrl());

    $this->post(route('admin.bots.verification.store', $bot))
        ->assertRedirect(route('admin.bots.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Vérification terminée.']);

    $bot->refresh();
    expect($bot->status)->toBe($expected)
        ->and($bot->status_checked_at)->not->toBeNull()
        ->and(telegramRequests('getWebhookInfo')->isNotEmpty())->toBe($callsWebhookInfo);

    $this->get(route('admin.bots.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bots.0.status', $expected->value)
        ->where('bots.0.statusCheckedAt', $bot->status_checked_at->utc()->toIso8601ZuluString()));
})->with([
    'connected' => ['getMe.ok', 'getWebhookInfo.ok', null, BotStatus::Connected, true],
    'webhook error' => ['getMe.ok', 'getWebhookInfo.error', null, BotStatus::WebhookError, true],
    'token revoked' => ['getMe.unauthorized', 'getWebhookInfo.ok', null, BotStatus::TokenRejected, false],
    'webhook not set' => ['getMe.ok', 'getWebhookInfo.not_set', null, BotStatus::WebhookNotConfigured, true],
    'another webhook url' => ['getMe.ok', 'getWebhookInfo.ok', 'https://other.example.test/hook', BotStatus::WebhookNotConfigured, true],
]);

it('records the time of the last webhook delivery error in UTC', function () {
    $bot = TelegramBot::factory()->create();
    fakeTelegram(['getMe' => 'getMe.ok', 'getWebhookInfo' => 'getWebhookInfo.error'], $bot->webhookUrl());

    $this->post(route('admin.bots.verification.store', $bot));

    expect($bot->refresh()->webhook_last_error_at->utc()->toIso8601ZuluString())->toBe('2026-12-18T09:32:00Z');

    $this->get(route('admin.bots.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bots.0.webhookLastErrorAt', '2026-12-18T09:32:00Z'));
});

it('changes nothing when Telegram cannot be reached during a check', function () {
    $checkedAt = '2026-12-01 10:00:00';
    $bot = TelegramBot::factory()->create(['status' => BotStatus::Connected, 'status_checked_at' => $checkedAt]);
    $logs = botLogs();
    Http::fake(['*' => Http::failedConnection()]);

    $this->post(route('admin.bots.verification.store', $bot))
        ->assertRedirect(route('admin.bots.index'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Telegram n\'a pas pu être joint. Réessayez.']);

    $bot->refresh();
    expect($bot->status)->toBe(BotStatus::Connected)
        ->and($bot->status_checked_at->format('Y-m-d H:i:s'))->toBe($checkedAt);
    expectNoLeak($logs, $bot->token());
});

// --- Secrets (INV-4) ------------------------------------------------------

it('never exposes the token or the webhook secret', function () {
    fakeHealthyTelegram();
    addBot()->assertSessionHasNoErrors();
    $bot = TelegramBot::query()->sole();
    $secret = $bot->webhook_secret;

    $row = (array) DB::table('telegram_bots')->first();
    expect($row['token_encrypted'])->not->toBe(BOT_TOKEN_A)->not->toContain(BOT_TOKEN_A)
        ->and($row['webhook_secret'])->not->toBe($secret)->not->toContain($secret);

    $response = $this->get(route('admin.bots.index'))->assertOk();
    $body = (string) $response->getContent();

    expect($body)->not->toContain(BOT_TOKEN_A)
        ->not->toContain($secret)
        ->not->toContain('token_encrypted')
        ->not->toContain('webhook_secret');

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/Bots')
        ->has('bots', 1, fn (Assert $props) => $props
            ->where('id', $bot->id)
            ->where('username', 'LantibanSAV_bot')
            ->where('telegramBotId', 7000000001)
            ->where('defaultTeamId', $this->support->id)
            ->where('status', 'connected')
            ->where('tokenRegisteredAt', $bot->token_registered_at->utc()->toIso8601ZuluString())
            ->has('statusCheckedAt')
            ->where('webhookLastErrorAt', null)
            ->where('name', 'Lantiban SAV'))
        ->has('teams', 2));

    expect(json_encode($bot->toArray()))->not->toContain(BOT_TOKEN_A)->not->toContain($secret);
});

it('keeps the token out of the old input after a refused add', function () {
    fakeTelegram(['getMe' => 'getMe.unauthorized']);

    addBot('Lantiban SAV', BOT_TOKEN_A)->assertSessionHasErrors('token');

    expect(session()->getOldInput('token'))->toBeNull()
        ->and(session()->getOldInput('name'))->toBe('Lantiban SAV');
});

it('keeps the token out of the old input after a malformed token', function () {
    $this->post(route('admin.bots.store'), ['name' => 'X', 'token' => 'bad token', 'default_team_id' => $this->support->id])
        ->assertSessionHasErrors('token');

    expect(session()->getOldInput('token'))->toBeNull();
});

it('lists the bots ordered by name and shows an empty list', function () {
    $this->get(route('admin.bots.index'))->assertInertia(fn (Assert $page) => $page->has('bots', 0));

    TelegramBot::factory()->create(['name' => 'Zeta']);
    TelegramBot::factory()->create(['name' => 'Alpha']);

    $this->get(route('admin.bots.index'))->assertInertia(fn (Assert $page) => $page
        ->where('bots.0.name', 'Alpha')
        ->where('bots.1.name', 'Zeta'));
});
