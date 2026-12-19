<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\SendNextReply;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Exceptions\SendFailed;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * INV-4 : ni le token, ni l'adresse de l'API, ni le texte de la réponse, ni
 * l'identifiant du chat chez Telegram dans les journaux ni dans l'exception du
 * job.
 */
function expectNoOutboundSecret(string $text): void
{
    expect($text)
        ->not->toContain('7100000001:TEST-outbound-secret-token')
        ->not->toContain('TEST-outbound-secret-token')
        ->not->toContain('api.telegram.org')
        ->not->toContain('Bonjour secret 42')
        ->not->toContain('5550001');
}

/**
 * Journaux écrits pendant le test.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function captureOutboundLogs(): ArrayObject
{
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logs): void {
        $logs->append($event);
    });

    return $logs;
}

/**
 * Tout le texte journalisé : messages, contextes et exceptions du contexte.
 *
 * @param  ArrayObject<int, MessageLogged>  $logs
 */
function outboundLoggedText(ArrayObject $logs): string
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

function secretReply(Conversation $conversation): Message
{
    return Message::factory()->for($conversation)->outgoing(User::factory()->admin()->create())->pending()
        ->create(['content' => 'Bonjour secret 42']);
}

it('logs only ids, code and reason when Telegram refuses a reply', function () {
    $logs = captureOutboundLogs();
    fakeTelegram(['sendMessage' => 'sendMessage.blocked']);
    $conversation = outboundConversation();
    $reply = secretReply($conversation);

    runSendJob($conversation->telegram_chat_id);

    $warnings = collect($logs)->filter(fn ($log): bool => $log->message === 'Telegram reply failed');
    expect($warnings)->toHaveCount(1)
        ->and($warnings->first()->context)->toBe(['message_id' => $reply->id, 'code' => 403, 'failure' => 'bot_blocked']);
    expectNoOutboundSecret(outboundLoggedText($logs));
});

it('logs nothing sensitive on the uncertain path', function () {
    $logs = captureOutboundLogs();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received for https://api.telegram.org/bot7100000001:TEST-outbound-secret-token/sendMessage'));
    $conversation = outboundConversation();
    $reply = secretReply($conversation);

    runSendJob($conversation->telegram_chat_id);

    expect($reply->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($reply->fresh()->error_message)->toBeNull();
    $warnings = collect($logs)->filter(fn ($log): bool => $log->message === 'Telegram reply failed');
    expect($warnings->first()->context)->toBe(['message_id' => $reply->id, 'code' => null, 'failure' => 'uncertain']);
    expectNoOutboundSecret(outboundLoggedText($logs));
});

it('stores no secret in the database error of a failed reply', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.server_error']);
    $conversation = outboundConversation();
    $reply = secretReply($conversation);
    $this->freezeTime();

    foreach ([5, 30, 120, 0] as $delay) {
        runSendJob($conversation->telegram_chat_id);
        $this->travel($delay)->seconds();
    }

    expect($reply->fresh()->error_message)->toBe('Internal Server Error');
    expectNoOutboundSecret((string) $reply->fresh()->error_message);
});

it('rethrows a database error from the job without the text, the bindings or the previous exception', function () {
    $pdo = new PDOException('SQLSTATE[23505]: Unique violation: duplicate key value (5550001)');
    (new ReflectionProperty(PDOException::class, 'code'))->setValue($pdo, '23505');
    $query = new QueryException('pgsql', 'update "messages" set "content" = ? where "telegram_chat_id" = 5550001', ['Bonjour secret 42'], $pdo);
    $this->mock(SendNextReply::class)->shouldReceive('handle')->andThrow($query);
    $logs = captureOutboundLogs();

    try {
        runSendJob(1);
        $this->fail('SendFailed expected.');
    } catch (SendFailed $e) {
        expect($e->getMessage())->toBe('QueryException SQLSTATE 23505')
            ->and($e->getPrevious())->toBeNull();
        expectNoOutboundSecret((string) $e);
    }

    (new SendPendingMessages(7))->failed($e);
    $warnings = collect($logs)->filter(fn ($log): bool => $log->message === 'Telegram reply job failed');
    expect($warnings->first()->context)->toBe(['telegram_chat_id' => 7]);
    expectNoOutboundSecret(outboundLoggedText($logs));
});

it('releases the chat lock even when the action throws', function () {
    $this->mock(SendNextReply::class)->shouldReceive('handle')->andThrow(new RuntimeException('boom Bonjour secret 42'));

    try {
        runSendJob(1);
    } catch (SendFailed) {
    }

    expect(Cache::lock(SendPendingMessages::lockKey(1), 5)->get())->toBeTrue();
});

/**
 * Conversation dont le bot a un token connu, avec une réponse `pending` qui porte
 * un fichier, une légende et un nom secrets.
 *
 * @return array{0: Conversation, 1: Message}
 */
function secretFileReply(): array
{
    Storage::fake('attachments');
    $conversation = outboundConversation(bot: TelegramBot::factory()->create(['token_encrypted' => '7100000003:TEST-upload-secret']));
    $path = '2026/12/'.Str::uuid();
    Storage::disk('attachments')->put($path, 'SECRET-FILE-BYTES');
    $reply = Message::factory()->for($conversation)->outgoing(User::factory()->admin()->create())->pending()
        ->create(['message_type' => MessageType::Document, 'content' => 'Légende secrète']);
    AttachmentFactory::new()->stored($path)->create(['message_id' => $reply->id, 'original_name' => 'nom-secret.pdf', 'mime_type' => 'application/pdf', 'telegram_file_id' => null]);

    return [$conversation, $reply];
}

function expectNoUploadSecret(string $text): void
{
    expect($text)
        ->not->toContain('7100000003')
        ->not->toContain('TEST-upload-secret')
        ->not->toContain('api.telegram.org')
        ->not->toContain('SECRET-FILE-BYTES')
        ->not->toContain('nom-secret')
        ->not->toContain('Légende secrète')
        ->not->toContain('OUT-DOC-1');
}

function storedUploadTraces(ArrayObject $logs): string
{
    return outboundLoggedText($logs)
        .json_encode(DB::table('failed_jobs')->get()->all())
        .json_encode(DB::table('messages')->pluck('error_message')->all())
        .json_encode(DB::table('activity_logs')->pluck('details')->all());
}

it('leaks nothing of an accepted file send, though the file id is stored', function () {
    $logs = captureOutboundLogs();
    [$conversation, $reply] = secretFileReply();
    fakeTelegram(['sendDocument' => 'sendDocument.ok']);

    runSendJob($conversation->telegram_chat_id);

    // Le fichier est bien parti et l'identifiant de fichier est gardé en base (seul endroit permis).
    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and(DB::table('attachments')->value('telegram_file_id'))->toBe('OUT-DOC-1');
    expectNoUploadSecret(storedUploadTraces($logs));
});

it('leaks nothing on the failure paths of a file send: 5xx, refusal and no answer', function () {
    $logs = captureOutboundLogs();
    [$conversation, $reply] = secretFileReply();
    $this->freezeTime();
    fakeTelegram(['sendDocument' => 'sendMessage.server_error']);

    foreach ([5, 30, 120, 0] as $delay) {
        runSendJob($conversation->telegram_chat_id);
        $this->travel($delay)->seconds();
    }
    expect($reply->fresh()->send_failure)->toBe(SendFailure::Unreachable);

    // Un délai dépassé sur l'envoi suivant, dont l'adresse (avec le token) est dans l'exception d'origine.
    $second = Message::factory()->for($conversation)->outgoing(User::factory()->admin()->create())->pending()
        ->create(['message_type' => MessageType::Document, 'content' => 'Légende secrète']);
    AttachmentFactory::new()->stored(DB::table('attachments')->value('storage_path'))->create(['message_id' => $second->id, 'original_name' => 'nom-secret.pdf', 'mime_type' => 'application/pdf', 'telegram_file_id' => null]);
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out for https://api.telegram.org/bot7100000003:TEST-upload-secret/sendDocument'));
    runSendJob($conversation->telegram_chat_id);

    expect($second->fresh()->send_failure)->toBe(SendFailure::Uncertain);
    expectNoUploadSecret(storedUploadTraces($logs));
});
