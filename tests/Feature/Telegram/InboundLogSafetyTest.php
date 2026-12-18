<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramUpdate;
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
        ->not->toContain('Routeur abîmé')
        ->not->toContain('PHOTO-FILE-L')
        ->not->toContain('DOC-FILE-ID')
        ->not->toContain('facture-2025-118.pdf')
        ->not->toContain('livraison demain')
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

it('logs no message text, topic name or member name for group, topic and member updates', function () {
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);

    foreach ([
        'group_text_revendeurs', 'group_new_title', 'forum_topic_created_livraisons', 'forum_topic_edited_livraisons',
        'forum_text_factures', 'my_chat_member_kicked', 'chat_member_promoted', 'group_new_members', 'group_left_member',
    ] as $fixture) {
        postTelegramUpdate($bot, telegramUpdate($fixture), LOG_SECRET)->assertOk();
    }

    expect(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(9);
    expect(loggedText($logs))
        ->not->toContain('Bonjour, quand arrive')
        ->not->toContain('Revendeurs Tana')
        ->not->toContain('Livraisons')
        ->not->toContain('Factures')
        ->not->toContain('Lova')
        ->not->toContain('Hery')
        ->not->toContain(LOG_SECRET)
        ->not->toContain($bot->token());
});

it('logs no group or member content when a group update fails three times', function () {
    config(['queue.default' => 'database']);
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);
    $broken = telegramUpdate('my_chat_member_kicked');
    unset($broken['my_chat_member']['new_chat_member']['user']);
    postTelegramUpdate($bot, $broken, LOG_SECRET)->assertOk();
    Conversation::created(fn () => throw new RuntimeException('boom'));
    postTelegramUpdate($bot, telegramUpdate('group_text_revendeurs'), LOG_SECRET)->assertOk();

    for ($run = 0; $run < 6; $run++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);
        $this->travel(1)->minutes();
    }

    $text = loggedText($logs);
    expect($text)->toContain('Telegram update failed')
        ->not->toContain('Bonjour, quand arrive')
        ->not->toContain('Revendeurs Tana')
        ->not->toContain('Lantiban SAV')
        ->not->toContain('LantibanSAV_bot')
        ->not->toContain(LOG_SECRET)
        ->not->toContain($bot->token());
});

it('logs no caption, file reference or edited text for files and edits', function () {
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);

    foreach (['private_photo_caption', 'private_document_pdf', 'private_photo_caption_edited', 'forum_text_livraisons', 'forum_text_livraisons_edited'] as $fixture) {
        postTelegramUpdate($bot, telegramUpdate($fixture), LOG_SECRET)->assertOk();
    }

    expect(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(5);
    expectNoSensitiveData(loggedText($logs), $bot);
});

it('logs no caption or file reference when a file update fails three times', function () {
    config(['queue.default' => 'database']);
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));
    $bot = telegramBotWithSecret(LOG_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_photo_caption'), LOG_SECRET)->assertOk();
    Conversation::created(fn () => throw new RuntimeException('boom'));

    for ($run = 0; $run < 3; $run++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);
        $this->travel(1)->minutes();
    }

    $text = loggedText($logs);
    expect($text)->toContain('Telegram update failed');
    expectNoSensitiveData($text, $bot);
});
