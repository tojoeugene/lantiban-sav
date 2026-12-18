<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\ProcessUpdate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

const PU_SECRET = 'process-update-secret-0123456789';

/**
 * Pose un update puis fait tourner le vrai worker 3 fois (file `database`), en
 * avançant l'horloge au-delà du délai entre deux tentatives.
 */
function runWorkerThreeTimes(): void
{
    for ($run = 0; $run < 3; $run++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);
        test()->travel(1)->minutes();
    }
}

function assertNothingStoredFromAnUpdate(): void
{
    expect(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
}

it('marks a message from a channel as ignored without chat or conversation', function (string $fixture) {
    $bot = telegramBotWithSecret(PU_SECRET);

    postTelegramUpdate($bot, telegramUpdate($fixture), PU_SECRET)->assertOk();

    $update = TelegramUpdate::query()->sole();
    expect($update->status)->toBe(UpdateStatus::Ignored)
        ->and($update->processed_at)->not->toBeNull();
    assertNothingStoredFromAnUpdate();
})->with(['channel_post', 'edited_channel_post', 'callback_query', 'group_text', 'edited_message']);

it('stores the update type of each fixture', function (string $fixture, string $type) {
    $bot = telegramBotWithSecret(PU_SECRET);

    postTelegramUpdate($bot, telegramUpdate($fixture), PU_SECRET)->assertOk();

    expect(TelegramUpdate::query()->sole()->update_type)->toBe($type);
})->with([
    ['channel_post', 'channel_post'],
    ['edited_channel_post', 'edited_channel_post'],
    ['callback_query', 'callback_query'],
    ['edited_message', 'edited_message'],
    ['private_text', 'message'],
]);

it('marks an unknown update type as ignored', function () {
    $bot = telegramBotWithSecret(PU_SECRET);

    postTelegramUpdate($bot, ['update_id' => 900000099, 'poll' => ['id' => 'x']], PU_SECRET)->assertOk();

    expect(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Ignored);
});

it('records one message, one unread and one event when the job runs twice for one update', function () {
    Event::fake([MessageReceived::class]);
    $bot = telegramBotWithSecret(PU_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_text'), PU_SECRET)->assertOk();
    $update = TelegramUpdate::query()->sole();

    // Deux workers concurrents : l'update est repassé en `received` entre les deux.
    $update->forceFill(['status' => UpdateStatus::Received])->save();
    dispatch_sync(new ProcessUpdate($update->id));

    expect(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
    Event::assertDispatchedTimes(MessageReceived::class, 1);
    expect(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Processed);
});

it('does nothing for an update that is no longer received', function () {
    $bot = telegramBotWithSecret(PU_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_text'), PU_SECRET)->assertOk();
    $update = TelegramUpdate::query()->sole();

    dispatch_sync(new ProcessUpdate($update->id));

    expect(Message::query()->count())->toBe(1)
        ->and($update->fresh()?->attempts)->toBe(1);
});

it('fails an update after 3 attempts and stores nothing from it', function () {
    config(['queue.default' => 'database']);
    $bot = telegramBotWithSecret(PU_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_without_chat'), PU_SECRET)->assertOk();

    runWorkerThreeTimes();

    $update = TelegramUpdate::query()->sole();
    expect($update->status)->toBe(UpdateStatus::Failed)
        ->and($update->attempts)->toBe(3)
        ->and($update->error_message)->toBe('MalformedUpdate: message.chat missing')
        ->and($update->error_message)->not->toContain('Message sans discussion')
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and((string) DB::table('failed_jobs')->value('exception'))->not->toContain('Message sans discussion');
    assertNothingStoredFromAnUpdate();
});

it('rolls everything back when a failure happens after the participant and chat are written', function () {
    config(['queue.default' => 'database']);
    Conversation::created(fn () => throw new RuntimeException('boom'));
    $bot = telegramBotWithSecret(PU_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_text'), PU_SECRET)->assertOk();

    runWorkerThreeTimes();

    $update = TelegramUpdate::query()->sole();
    expect($update->status)->toBe(UpdateStatus::Failed)
        ->and($update->attempts)->toBe(3)
        ->and($update->error_message)->toBe('RuntimeException')
        ->and($update->error_message)->not->toContain('boom');
    assertNothingStoredFromAnUpdate();
});

it('processes an update normally through the real worker', function () {
    config(['queue.default' => 'database']);
    $bot = telegramBotWithSecret(PU_SECRET);
    postTelegramUpdate($bot, telegramUpdate('private_text'), PU_SECRET)->assertOk();

    expect(DB::table('jobs')->where('queue', 'telegram-inbound')->count())->toBe(1);
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-inbound', '--once' => true]);

    expect(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Processed)
        ->and(Message::query()->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});
