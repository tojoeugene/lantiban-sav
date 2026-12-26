<?php

use App\Console\Heartbeat;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\AttachmentFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

// Reprise du travail perdu (E06-REQ-13, Q82) : la commande relance les jobs
// existants, sans appeler Telegram ni changer un statut.
const LW_SECRET = 'lost-work-secret-0123456789';

// Mo. Toute la suite tourne dans un seul processus, qui dépasse les 128 Mo par
// défaut : le worker s'arrêterait après un seul travail.
const TEST_WORKER_MEMORY = 2048;

function lostReply(Conversation $conversation, string $content = 'Bonjour'): Message
{
    return Message::factory()->for($conversation)->outgoing(User::factory()->admin()->create())->pending()
        ->create(['content' => $content]);
}

function lostAttachment(Conversation $conversation): Attachment
{
    return AttachmentFactory::new()->pending()->create([
        'message_id' => Message::factory()->for($conversation)->create()->id,
        'telegram_file_id' => 'PHOTO-FILE-L',
        'original_name' => null,
        'mime_type' => null,
        'size' => null,
    ]);
}

/**
 * Update reçu dont le job est perdu : resté `received`, rien en file.
 */
function lostUpdate(string $fixture = 'private_text'): TelegramUpdate
{
    $default = config('queue.default');
    config(['queue.default' => 'database']);
    postTelegramUpdate(telegramBotWithSecret(LW_SECRET), telegramUpdate($fixture), LW_SECRET)->assertOk();
    DB::table('jobs')->delete();
    config(['queue.default' => $default]);

    return TelegramUpdate::query()->latest('id')->firstOrFail();
}

function scheduledTasks(): array
{
    app(Kernel::class)->bootstrap();

    return collect(app(Schedule::class)->events())->keyBy('description')->all();
}

beforeEach(function () {
    Storage::fake('attachments');
});

it('requeues a lost update, reply and attachment from the scheduler, and the workers process them', function () {
    config(['queue.default' => 'database']);
    fakeTelegram(['sendMessage' => 'sendMessage.ok', 'getFile' => 'getFile.pixel']);
    fakeTelegramFile(['pixel.png']);
    $update = lostUpdate();
    $conversation = outboundConversation();
    $reply = lostReply($conversation);
    $attachment = lostAttachment($conversation);
    $logged = captureLogs();

    $this->travel(11)->minutes();
    scheduledTasks()['sav:requeue-lost-work']->run(app());

    expect(DB::table('jobs')->orderBy('queue')->pluck('queue')->all())
        ->toBe(['default', 'telegram-inbound', 'telegram-outbound'])
        ->and(collect($logged)->firstWhere('message', 'Waiting work found, relaunched if not already queued')?->context)
        ->toBe(['updates' => 1, 'reply_chats' => 1, 'attachments' => 1]);
    // La reprise n'appelle pas Telegram et ne change aucun statut.
    Http::assertNothingSent();
    expect($update->fresh()->status)->toBe(UpdateStatus::Received)
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($attachment->fresh()->status)->toBe(AttachmentStatus::Pending);

    runQueueWorkerOnce('telegram-outbound');
    runQueueWorkerOnce('telegram-inbound');
    runQueueWorkerOnce('default');

    expect($update->fresh()->status)->toBe(UpdateStatus::Processed)
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and($attachment->fresh()->status)->toBe(AttachmentStatus::Stored);
});

it('queues one job per chat, however many replies wait', function () {
    $conversation = outboundConversation();
    lostReply($conversation, 'Premier');
    lostReply($conversation, 'Second');
    Queue::fake();
    $this->travel(11)->minutes();

    $this->artisan('sav:requeue-lost-work')
        ->expectsOutput('Travail en attente trouvé : 0 update(s), 1 chat(s) avec des réponses, 0 pièce(s) jointe(s) ; relancé s\'il n\'est pas déjà en file.')
        ->assertSuccessful();

    Queue::assertPushed(SendPendingMessages::class, 1);
    Queue::assertPushedOn('telegram-outbound', SendPendingMessages::class, fn (SendPendingMessages $job): bool => $job->chatId === $conversation->telegram_chat_id);
});

it('queues nothing for work waiting less than 10 minutes', function () {
    $conversation = outboundConversation();
    lostUpdate();
    lostReply($conversation);
    lostAttachment($conversation);
    Queue::fake();
    $logged = captureLogs();
    $this->travel(5)->minutes();

    $this->artisan('sav:requeue-lost-work')
        ->expectsOutput('Travail en attente trouvé : 0 update(s), 0 chat(s) avec des réponses, 0 pièce(s) jointe(s) ; relancé s\'il n\'est pas déjà en file.')
        ->assertSuccessful();

    Queue::assertNothingPushed();
    expect($logged)->toHaveCount(0);
});

it('never queues a note, even forced to pending, nor anything in a final status', function () {
    $conversation = outboundConversation();
    $author = User::factory()->admin()->create();
    $note = Message::factory()->for($conversation)->internal($author)->create();
    $note->forceFill(['send_status' => SendStatus::Pending])->save();
    foreach ([SendStatus::Sent, SendStatus::Failed] as $status) {
        lostReply($conversation)->forceFill(['send_status' => $status])->save();
    }
    $message = Message::factory()->for($conversation)->create();
    AttachmentFactory::new()->stored('2026/12/x')->create(['message_id' => $message->id]);
    AttachmentFactory::new()->failed()->create(['message_id' => $message->id]);
    AttachmentFactory::new()->tooLarge()->create(['message_id' => $message->id]);
    foreach (['private_text' => UpdateStatus::Processed, 'private_text_second' => UpdateStatus::Ignored, 'private_text_third' => UpdateStatus::Failed] as $fixture => $status) {
        lostUpdate($fixture)->forceFill(['status' => $status])->save();
    }
    Queue::fake();
    $this->travel(11)->minutes();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('leaves alone an old reply that an agent has just retried', function () {
    $reply = lostReply(outboundConversation());
    DB::table('messages')->where('id', $reply->id)->update(['created_at' => now()->subDays(3), 'updated_at' => now()]);
    Queue::fake();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('turns an already attempted reply into « Envoi incertain », without any call', function () {
    config(['queue.default' => 'database']);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $reply = lostReply(outboundConversation());
    $reply->forceFill(['send_attempted_at' => now()])->save();
    $this->travel(11)->minutes();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();
    runQueueWorkerOnce('telegram-outbound');

    expect($reply->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($reply->fresh()->send_failure)->toBe(SendFailure::Uncertain);
    Http::assertNothingSent();
});

it('adds nothing while the unique lock of the queued job is held', function () {
    $reply = lostReply(outboundConversation());
    Queue::fake();
    SendPendingMessages::dispatchFor($reply);
    DB::table('messages')->where('id', $reply->id)->update(['updated_at' => now()->subMinutes(11)]);

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();

    Queue::assertPushed(SendPendingMessages::class, 1);
});

it('sends once when the job is still queued after its unique lock expired', function () {
    config(['queue.default' => 'database']);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $reply = lostReply(outboundConversation());
    SendPendingMessages::dispatchFor($reply);
    $this->travel(11)->minutes();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();
    expect(DB::table('jobs')->count())->toBe(2);
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-outbound', '--stop-when-empty' => true, '--memory' => TEST_WORKER_MEMORY]);

    Http::assertSentCount(1);
    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('keeps the delay and the order when the original job waits for a 429', function () {
    config(['queue.default' => 'database']);
    $this->freezeTime();
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests', 'parameters' => ['retry_after' => 1800]], 429)
        ->push(telegramFixture('sendMessage.ok'))
        ->push(telegramFixture('sendMessage.ok_556'))]);
    $conversation = outboundConversation();
    $first = lostReply($conversation, 'Premier');
    $second = lostReply($conversation, 'Second');
    SendPendingMessages::dispatch($conversation->telegram_chat_id);
    runQueueWorkerOnce('telegram-outbound');
    $this->travel(11)->minutes();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();
    expect(DB::table('jobs')->count())->toBe(2);
    runQueueWorkerOnce('telegram-outbound');

    // Le doublon attend le reste du délai, sans appel.
    Http::assertSentCount(1);
    expect(DB::table('jobs')->count())->toBe(2)
        ->and((int) DB::table('jobs')->max('available_at'))->toBe(now()->addSeconds(1800 - 660)->getTimestamp());

    $this->travel(20)->minutes();
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'telegram-outbound', '--stop-when-empty' => true, '--memory' => TEST_WORKER_MEMORY]);

    expect(Http::recorded()->map(fn (array $pair): string => $pair[0]['text'])->all())->toBe(['Premier', 'Premier', 'Second'])
        ->and($first->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and($second->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('ends the extra job without effect when another one is sending', function () {
    config(['queue.default' => 'database']);
    $this->freezeTime();
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $reply = lostReply($conversation);
    $this->travel(11)->minutes();
    $lock = Cache::lock(SendPendingMessages::lockKey($conversation->telegram_chat_id), 90);
    $lock->get();

    $this->artisan('sav:requeue-lost-work')->assertSuccessful();
    runQueueWorkerOnce('telegram-outbound');

    Http::assertNothingSent();
    expect(DB::table('jobs')->count())->toBe(1);

    $lock->release();
    runSendJob($conversation->telegram_chat_id);
    $this->travel(2)->seconds();
    runQueueWorkerOnce('telegram-outbound');

    Http::assertSentCount(1);
    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('changes nothing when Redis is down', function () {
    Http::fake();
    $update = lostUpdate();
    $conversation = outboundConversation();
    $reply = lostReply($conversation);
    $attachment = lostAttachment($conversation);
    $this->travel(11)->minutes();
    config(['queue.default' => 'redis', 'database.redis.default.port' => 1, 'database.redis.default.max_retries' => 0]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstance('redis');

    expect(fn () => Artisan::call('sav:requeue-lost-work'))->toThrow(RedisException::class);

    Http::assertNothingSent();
    expect($update->fresh()->status)->toBe(UpdateStatus::Received)
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($attachment->fresh()->status)->toBe(AttachmentStatus::Pending);
});

it('schedules the recovery every 5 minutes, the heartbeat every minute and the backup last, in process', function () {
    $tasks = scheduledTasks();

    expect(array_map(fn ($task): string => $task->expression, $tasks))->toBe([
        'sav:scheduler-heartbeat' => '* * * * *',
        'sav:requeue-lost-work' => '*/5 * * * *',
        'sav:backup' => '0 2 * * *',
    ])->and(array_filter($tasks, fn ($task): bool => $task->command !== null || $task->withoutOverlapping))->toBe([]);

    expect(Heartbeat::age(Heartbeat::SCHEDULER))->toBeNull();
    $tasks['sav:scheduler-heartbeat']->run(app());
    expect(Heartbeat::age(Heartbeat::SCHEDULER))->toBe(0);
});
