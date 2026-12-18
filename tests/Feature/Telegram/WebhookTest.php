<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\ProcessUpdate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

const WEBHOOK_SECRET = 'test-webhook-secret-0123456789';

it('refuses an update without the secret header, or with a wrong one', function (?string $sent) {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    postTelegramUpdate($bot, telegramUpdate('private_text'), $sent)->assertForbidden();

    expect(TelegramUpdate::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'no header' => [null],
    'wrong secret' => ['not-the-secret'],
    'secret prefix' => ['test-webhook-secret'],
]);

it('refuses every request for a bot whose webhook secret is null', function () {
    Queue::fake();
    $bot = TelegramBot::factory()->create(['webhook_secret' => null]);

    postTelegramUpdate($bot, telegramUpdate('private_text'), 'anything')->assertForbidden();
    postTelegramUpdate($bot, telegramUpdate('private_text'), '')->assertForbidden();

    expect(TelegramUpdate::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('answers 404 for an unknown or non-numeric bot', function (string $id) {
    Queue::fake();

    $this->call('POST', "/webhooks/telegram/{$id}", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => WEBHOOK_SECRET,
    ], (string) json_encode(telegramUpdate('private_text')))->assertNotFound();

    expect(TelegramUpdate::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['unknown id' => ['999999999'], 'non numeric' => ['abc']]);

it('accepts Telegram without session or CSRF token', function () {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    $response = postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET);

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();
});

it('stores a valid update once and queues its processing without processing it', function () {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)
        ->assertOk()
        ->assertExactJson(['ok' => true]);

    $update = TelegramUpdate::query()->sole();
    expect($update->telegram_bot_id)->toBe($bot->id)
        ->and($update->update_id)->toBe(900000001)
        ->and($update->update_type)->toBe('message')
        ->and($update->payload)->toEqual(telegramUpdate('private_text'))
        ->and($update->status)->toBe(UpdateStatus::Received)
        ->and($update->attempts)->toBe(0)
        ->and($update->received_at)->not->toBeNull()
        ->and($update->processed_at)->toBeNull();

    Queue::assertPushed(ProcessUpdate::class, 1);
    Queue::assertPushedOn('telegram-inbound', ProcessUpdate::class, fn (ProcessUpdate $job) => $job->updateId === $update->id);
    expect(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('answers 200 for a duplicate without a second row or job', function () {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)->assertOk();
    postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)->assertOk();

    expect(TelegramUpdate::query()->count())->toBe(1);
    Queue::assertPushed(ProcessUpdate::class, 1);
});

it('records one message when the same update is posted twice with the sync queue', function () {
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)->assertOk();
    postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)->assertOk();

    expect(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('stores and processes the same update id separately for two bots', function () {
    $botA = telegramBotWithSecret('secret-of-bot-a-0123456789');
    $botB = telegramBotWithSecret('secret-of-bot-b-0123456789');

    postTelegramUpdate($botA, telegramUpdate('private_text'), 'secret-of-bot-a-0123456789')->assertOk();
    postTelegramUpdate($botB, telegramUpdate('private_text'), 'secret-of-bot-b-0123456789')->assertOk();

    expect(TelegramUpdate::query()->count())->toBe(2)
        ->and(Conversation::query()->count())->toBe(2);

    foreach ([$botA, $botB] as $bot) {
        $conversation = Conversation::query()->whereHas('chat', fn ($q) => $q->where('telegram_bot_id', $bot->id))->sole();
        expect($conversation->team_id)->toBe($bot->default_team_id);
    }
});

it('answers 422 for a malformed body and stores nothing', function (array|string $body) {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    postTelegramUpdate($bot, $body, WEBHOOK_SECRET)->assertStatus(422);

    expect(TelegramUpdate::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'no update_id' => fn () => telegramUpdate('malformed_no_update_id'),
    'string update_id' => fn () => telegramUpdate('malformed_string_update_id'),
    'not JSON' => '{"update_id": 1,',
    'empty body' => '',
    'JSON scalar' => '42',
    'JSON array' => '[1, 2, 3]',
]);

it('keeps the update intact even when it carries untrimmed or empty strings', function () {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);
    $update = telegramUpdate('private_text');
    $update['message']['text'] = '  texte avec espaces  ';
    $update['message']['empty'] = '';

    postTelegramUpdate($bot, $update, WEBHOOK_SECRET)->assertOk();

    expect(TelegramUpdate::query()->sole()->payload)->toEqual($update);
});

it('answers 5xx and leaves no row when the queue push fails, so Telegram resends', function () {
    config([
        'queue.default' => 'broken',
        'queue.connections.broken' => ['driver' => 'redis', 'connection' => 'not_configured', 'queue' => 'default', 'retry_after' => 90],
    ]);
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    $response = postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET);

    expect($response->getStatusCode())->toBeGreaterThanOrEqual(500)
        ->and(TelegramUpdate::query()->count())->toBe(0);
});

it('never puts the secret or the token in the response bodies', function () {
    Queue::fake();
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);
    $token = $bot->token();

    $bodies = [
        postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET)->getContent(),
        postTelegramUpdate($bot, telegramUpdate('private_text'), 'wrong')->getContent(),
        postTelegramUpdate($bot, telegramUpdate('malformed_no_update_id'), WEBHOOK_SECRET)->getContent(),
        $this->call('POST', '/webhooks/telegram/999999999', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->getContent(),
    ];

    foreach ($bodies as $body) {
        expect($body)->not->toContain(WEBHOOK_SECRET)->not->toContain($token);
    }
});

it('has no web, auth or session middleware on the webhook route', function () {
    $route = app('router')->getRoutes()->getByName('webhooks.telegram');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toContain('POST')
        ->and($route->uri())->toBe('webhooks/telegram/{bot}')
        ->and(array_intersect($route->gatherMiddleware(), ['web', 'auth', 'guest']))->toBe([]);
});

it('refuses two updates with the same bot and update id in the database', function () {
    $bot = telegramBotWithSecret();
    $row = [
        'telegram_bot_id' => $bot->id,
        'update_id' => 900000001,
        'update_type' => 'message',
        'payload' => '{}',
        'status' => 'received',
        'received_at' => now(),
    ];

    TelegramUpdate::query()->insert($row);
    TelegramUpdate::query()->insert($row);
})->throws(UniqueConstraintViolationException::class);

it('keeps empty JSON objects as objects in the stored payloads', function () {
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);
    $raw = (string) file_get_contents(base_path('tests/Fixtures/telegram/updates/private_empty_object.json'));

    postTelegramUpdate($bot, $raw, WEBHOOK_SECRET)->assertOk();

    // Texte JSONB tel que PostgreSQL le renvoie : `{}` reste un objet, `[]` un tableau.
    $payload = (string) DB::table('telegram_updates')->value('payload');
    $rawMessage = (string) DB::table('messages')->value('raw_payload');

    foreach ([$payload, $rawMessage] as $stored) {
        expect($stored)->toContain('"write_access_allowed": {}')
            ->and($stored)->toContain('"entities": []')
            ->and($stored)->not->toContain('"write_access_allowed": []');
    }
});

it('never echoes the secret or the update text in a 5xx, even in debug mode without Accept header', function () {
    config([
        'app.debug' => true,
        'queue.default' => 'broken',
        'queue.connections.broken' => ['driver' => 'redis', 'connection' => 'not_configured', 'queue' => 'default', 'retry_after' => 90],
    ]);
    $bot = telegramBotWithSecret(WEBHOOK_SECRET);

    $response = postTelegramUpdate($bot, telegramUpdate('private_text'), WEBHOOK_SECRET, acceptJson: false);

    expect($response->getStatusCode())->toBeGreaterThanOrEqual(500)
        ->and($response->headers->get('Content-Type'))->toContain('application/json')
        ->and($response->getContent())
        ->not->toContain(WEBHOOK_SECRET)
        ->not->toContain("n'est pas arrivée")
        ->not->toContain('n\u0027est pas arriv');
});

it('answers 404 for a bot id too long for an integer', function () {
    Queue::fake();

    $this->call('POST', '/webhooks/telegram/99999999999999999999', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => WEBHOOK_SECRET,
    ], (string) json_encode(telegramUpdate('private_text')))->assertNotFound();

    expect(TelegramUpdate::query()->count())->toBe(0);
});

it('uses a UTC session time zone on PostgreSQL (INV-5)', function () {
    expect(config('database.connections.pgsql.timezone'))->toBe('UTC')
        ->and(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});
