<?php

use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Domain\Telegram\TelegramClient;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function storeUpdateRow(TelegramBot $bot, int $updateId): void
{
    TelegramUpdate::query()->insert([
        'telegram_bot_id' => $bot->id,
        'update_id' => $updateId,
        'update_type' => 'message',
        'payload' => '{}',
        'status' => 'processed',
        'received_at' => now(),
    ]);
}

it('resumes after the last stored update and stores only the new one', function () {
    Queue::fake();
    $bot = TelegramBot::factory()->create();
    storeUpdateRow($bot, 900000001);
    fakeTelegram(['getUpdates' => 'getUpdates.two_updates']);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])
        ->expectsOutput('2 update(s) reçu(s), 1 nouveau(x).')
        ->assertExitCode(0);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/getUpdates')
        && $request['offset'] === 900000002
        && $request['timeout'] === 0
        && $request['allowed_updates'] === TelegramClient::ALLOWED_UPDATES);
    expect(TelegramUpdate::query()->where('telegram_bot_id', $bot->id)->count())->toBe(2)
        ->and(TelegramUpdate::query()->where('update_id', 900000002)->exists())->toBeTrue();
});

it('omits the offset when the bot has no update yet and processes through the same path', function () {
    $bot = TelegramBot::factory()->create();
    fakeTelegram(['getUpdates' => 'getUpdates.two_updates']);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])->assertExitCode(0);

    Http::assertSent(fn (Request $request) => ! isset($request->data()['offset']));
    expect(Message::query()->count())->toBe(2);
});

it('handles an empty batch', function () {
    $bot = TelegramBot::factory()->create();
    fakeTelegram(['getUpdates' => 'getUpdates.empty']);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])
        ->expectsOutput('0 update(s) reçu(s), 0 nouveau(x).')
        ->assertExitCode(0);
});

it('stops with a clear message when a webhook is active, without deleting it', function () {
    $bot = TelegramBot::factory()->create();
    fakeTelegram(['getUpdates' => 'getUpdates.conflict']);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])
        ->expectsOutputToContain('Un webhook est actif pour ce bot')
        ->assertExitCode(1);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'deleteWebhook'));
    Http::assertSentCount(1);
});

it('reports other Telegram errors without the token', function () {
    $bot = TelegramBot::factory()->create();
    Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 502, 'description' => 'Bad Gateway'], 502)]);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])
        ->expectsOutput('Telegram n\'a pas pu être joint (502).')
        ->assertExitCode(1);
});

it('refuses to run in production without calling Telegram', function () {
    $bot = TelegramBot::factory()->create();
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true])
        ->expectsOutputToContain('refusé avec APP_ENV=production')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('fails for an unknown bot', function () {
    $this->artisan('telegram:poll', ['bot' => 999999999, '--once' => true])
        ->expectsOutput('Bot introuvable.')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('skips a malformed update of the batch and keeps the others', function () {
    $bot = TelegramBot::factory()->create();
    $good = telegramUpdate('private_text');
    Http::fake(['*' => Http::response(['ok' => true, 'result' => [telegramUpdate('malformed_string_update_id'), $good]])]);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])
        ->expectsOutput('Update n° 1 ignoré : mal formé.')
        ->expectsOutput('2 update(s) reçu(s), 1 nouveau(x).')
        ->assertExitCode(0);

    expect(TelegramUpdate::query()->count())->toBe(1);
});

it('prints and logs neither the token nor message text', function () {
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = TelegramBot::factory()->create();
    fakeTelegram(['getUpdates' => 'getUpdates.two_updates']);

    $this->artisan('telegram:poll', ['bot' => $bot->id, '--once' => true, '--timeout' => 0])->assertExitCode(0);

    $output = Artisan::output();
    expect($output)->not->toContain($bot->token())->not->toContain('commande');

    foreach ($logs as $log) {
        $logged = $log->message.json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        expect($logged)->not->toContain($bot->token())
            ->not->toContain("n'est pas arrivée")
            ->not->toContain('n\\u0027est pas arriv')
            ->not->toContain('api.telegram.org');
    }
});
