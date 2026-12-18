<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\SendNextReply;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Exceptions\SendFailed;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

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
