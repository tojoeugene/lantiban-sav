<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Telegram\Models\TelegramBot;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

const LOG_SECRET = 'log-safety-secret-0123456789';

/**
 * Tout ce qui a été journalisé : message, contexte et exceptions en texte.
 *
 * @param  ArrayObject<int, MessageLogged>  $logs
 */
function loggedText(ArrayObject $logs): string
{
    $text = '';
    foreach ($logs as $log) {
        $text .= $log->message."\n".json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
        foreach ($log->context as $value) {
            if ($value instanceof Throwable) {
                $text .= (string) $value."\n";
            }
        }
    }

    return $text;
}

function expectNoSensitiveData(string $text, TelegramBot $bot): void
{
    expect($text)
        ->not->toContain("n'est pas arrivée")
        ->not->toContain('Message sans discussion')
        ->not->toContain(LOG_SECRET)
        ->not->toContain($bot->token())
        ->not->toContain('"update_id"')
        ->not->toContain('900000001');
}

it('logs nothing sensitive during a full ingest and processing', function () {
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);

    postTelegramUpdate($bot, telegramUpdate('private_text'), LOG_SECRET)->assertOk();
    postTelegramUpdate($bot, telegramUpdate('private_text'), 'wrong-secret')->assertForbidden();

    expectNoSensitiveData(loggedText($logs), $bot);
});

it('logs nothing sensitive when processing fails three times', function () {
    config(['queue.default' => 'database']);
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_without_chat'), LOG_SECRET)->assertOk();
    postTelegramUpdate($bot, telegramUpdate('private_text'), LOG_SECRET)->assertOk();
    Conversation::created(fn () => throw new RuntimeException('boom'));

    for ($run = 0; $run < 6; $run++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);
        $this->travel(1)->minutes();
    }

    $text = loggedText($logs);
    expectNoSensitiveData($text, $bot);
    expect($text)->toContain('Telegram update failed');
});
