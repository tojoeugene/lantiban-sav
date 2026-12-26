<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\RetryReply;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Events\MessageSendFailed;
use App\Domain\Messages\Events\MessageSent;
use App\Domain\Messages\Exceptions\SendFailed;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * Envoi des réponses (F07, R10, Q27, Q45) : le job lit les réponses `pending`
 * d'un chat, appelle `sendMessage` et écrit le résultat. Telegram est simulé
 * par les fixtures `sendMessage.*`.
 */
function pendingReplyIn(Conversation $conversation, string $content = 'Bonjour', ?Message $replyTo = null): Message
{
    $author = User::factory()->admin()->create();

    return Message::factory()->for($conversation)->outgoing($author)->pending()
        ->create(['content' => $content, 'reply_to_message_id' => $replyTo?->id]);
}

function sendMessageRequests(): array
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'))->all();
}

it('sends exactly one sendMessage with the topic and the quote, then marks the reply sent', function () {
    Event::fake([MessageSent::class, MessageSendFailed::class]);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation(forum: true);
    $quoted = Message::factory()->for($conversation)->create(['telegram_message_id' => 42]);
    $reply = pendingReplyIn($conversation, 'Bonjour', $quoted);

    $job = runSendJob($conversation->telegram_chat_id);

    $job->assertReleased(0);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api.telegram.org/bot7100000001:TEST-outbound-secret-token/sendMessage'
        && $request->data() === [
            'chat_id' => -1001234,
            'text' => 'Bonjour',
            'message_thread_id' => 12,
            'reply_parameters' => ['message_id' => 42, 'allow_sending_without_reply' => true],
        ]);
    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Sent)
        ->and($reply->telegram_message_id)->toBe(555)
        ->and($reply->telegram_date?->toIso8601ZuluString())->toBe('2026-12-18T13:20:00Z')
        ->and($reply->error_message)->toBeNull()
        ->and($reply->send_failure)->toBeNull();
    Event::assertDispatched(MessageSent::class, fn (MessageSent $event): bool => $event->messageId === $reply->id && $event->conversationId === $conversation->id);
    Event::assertNotDispatched(MessageSendFailed::class);
});

it('sends only chat_id and text to a private chat without quote', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id);

    Http::assertSent(fn (Request $request): bool => $request->data() === ['chat_id' => 5550001, 'text' => 'Bonjour']);
});

it('ends the job without release when nothing is pending', function () {
    Http::fake();
    $conversation = outboundConversation();

    runSendJob($conversation->telegram_chat_id)->assertNotReleased();

    Http::assertNothingSent();
});

it('writes the attempt date and commits it before the HTTP call', function () {
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $seen = [];
    Http::fake(function (Request $request) use ($reply, &$seen) {
        $seen[] = Message::query()->whereKey($reply->id)->first(['send_attempted_at', 'send_status']);

        return Http::response(telegramFixture('sendMessage.ok'));
    });

    runSendJob($conversation->telegram_chat_id);

    expect($seen)->toHaveCount(1)
        ->and($seen[0]->send_attempted_at)->not->toBeNull()
        ->and($seen[0]->send_status)->toBe(SendStatus::Pending)
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Sent);
});

it('marks a refused reply failed with its reason, the Telegram description and the French notice', function (string $fixture, SendFailure $failure, string $description, string $notice) {
    Event::fake([MessageSent::class, MessageSendFailed::class]);
    fakeTelegram(['sendMessage' => $fixture]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    $job = runSendJob($conversation->telegram_chat_id);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe($failure)
        ->and($reply->error_message)->toBe($description)
        ->and($reply->telegram_message_id)->toBeNull()
        ->and($failure->notice($reply->error_message))->toBe($notice);
    $job->assertReleased(0); // continue : plus rien d'autre en attente
    Http::assertSentCount(1);
    Event::assertDispatched(MessageSendFailed::class, fn (MessageSendFailed $event): bool => $event->messageId === $reply->id);
    Event::assertNotDispatched(MessageSent::class);

    // Le tour suivant ne renvoie rien : la réponse en échec n'est plus en attente.
    runSendJob($conversation->telegram_chat_id)->assertNotReleased();
    Http::assertSentCount(1);
})->with([
    'bot blocked' => ['sendMessage.blocked', SendFailure::BotBlocked, 'Forbidden: bot was blocked by the user', 'Le bot ne peut plus écrire dans cette discussion.'],
    'chat not found' => ['sendMessage.chat_not_found', SendFailure::ChatNotFound, 'Bad Request: chat not found', 'Discussion introuvable sur Telegram.'],
    'other refusal' => ['sendMessage.bad_request', SendFailure::Refused, 'Bad Request: message text is empty', "Telegram a refusé l'envoi : Bad Request: message text is empty"],
]);

it('classifies a refusal from its code and description', function () {
    expect(SendFailure::fromRefusal(403, 'Forbidden: bot was kicked from the group chat'))->toBe(SendFailure::BotBlocked)
        ->and(SendFailure::fromRefusal(400, 'Bad Request: CHAT NOT FOUND'))->toBe(SendFailure::ChatNotFound)
        ->and(SendFailure::fromRefusal(400, 'Bad Request: message is too long'))->toBe(SendFailure::Refused)
        ->and(SendFailure::fromRefusal(404, 'Not Found'))->toBe(SendFailure::Refused)
        ->and(SendFailure::fromRefusal(409, 'Conflict'))->toBe(SendFailure::Refused);
});

it('holds the whole bot for retry_after on a 429, without counting an attempt', function () {
    $this->freezeTime();
    fakeTelegram(['sendMessage' => ['sendMessage.too_many_requests', 'sendMessage.ok']]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $otherChat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $conversation->chat->telegram_bot_id, 'telegram_chat_id' => 5550002]);
    $other = ConversationFactory::new()->forChat($otherChat)->create();
    $otherReply = pendingReplyIn($other, 'Autre client');

    runSendJob($conversation->telegram_chat_id)->assertReleased(7);

    // Une limitation n'est pas une tentative : le compteur n'a pas bougé.
    expect(Cache::get("telegram:outbound:message:{$reply->id}:retries"))->toBeNull()
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($reply->fresh()->send_attempted_at)->toBeNull()
        ->and(sendMessageRequests())->toHaveCount(1);

    // Un autre chat du même bot attend aussi, sans appel.
    runSendJob($other->telegram_chat_id)->assertReleased(7);
    expect(sendMessageRequests())->toHaveCount(1)
        ->and($otherReply->fresh()->send_status)->toBe(SendStatus::Pending);

    // Avant la fin du délai : toujours en attente, délai restant.
    $this->travel(3)->seconds();
    runSendJob($conversation->telegram_chat_id)->assertReleased(4);
    expect(sendMessageRequests())->toHaveCount(1);

    $this->travel(4)->seconds();
    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and(sendMessageRequests())->toHaveCount(2);
});

it('waits 5 s without a retry_after on a 429', function () {
    $this->freezeTime();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests'], 429)]);
    $conversation = outboundConversation();
    pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(5);
});

it('retries a 5xx after 5, 30 and 120 seconds, then fails as unreachable after exactly 4 calls', function () {
    $this->freezeTime();
    Event::fake([MessageSent::class, MessageSendFailed::class]);
    fakeTelegram(['sendMessage' => 'sendMessage.server_error']);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $chatId = $conversation->telegram_chat_id;

    foreach ([5, 30, 120] as $delay) {
        runSendJob($chatId)->assertReleased($delay);
        $reply->refresh();
        expect($reply->send_status)->toBe(SendStatus::Pending)->and($reply->send_attempted_at)->toBeNull();

        // Une exécution lancée avant la fin de l'attente ne fait aucun appel.
        $calls = count(sendMessageRequests());
        runSendJob($chatId)->assertReleased($delay);
        expect(sendMessageRequests())->toHaveCount($calls);

        $this->travel($delay)->seconds();
    }

    $job = runSendJob($chatId);

    $job->assertReleased(0);
    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::Unreachable)
        ->and($reply->error_message)->toBe('Internal Server Error')
        ->and($reply->send_failure->notice($reply->error_message))->toBe('Telegram ne répond pas. Réessayez plus tard.')
        ->and(sendMessageRequests())->toHaveCount(4);
    Event::assertDispatchedTimes(MessageSendFailed::class, 1);
});

it('treats a connection that could not be made as temporary', function (?string $message) {
    $this->freezeTime();
    Http::fake(['api.telegram.org/*' => Http::failedConnection($message)]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(5);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Pending)->and($reply->send_attempted_at)->toBeNull()
        ->and(sendMessageRequests())->toHaveCount(1);
})->with([
    'host not resolved (cURL 6)' => [null],
    'connection refused (cURL 7)' => ['cURL error 7: Failed to connect to api.telegram.org port 443'],
    'connect timeout (cURL 28)' => ['cURL error 28: Connection timed out after 5001 milliseconds'],
]);

it('marks the reply uncertain, with one call and no release, when Telegram gave no answer', function (string $message) {
    Event::fake([MessageSendFailed::class]);
    Http::fake(['api.telegram.org/*' => Http::failedConnection($message)]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::Uncertain)
        ->and($reply->error_message)->toBeNull()
        ->and($reply->send_failure->notice(null))->toBe('Envoi incertain : vérifiez dans Telegram avant de réessayer')
        ->and(sendMessageRequests())->toHaveCount(1);
    Event::assertDispatched(MessageSendFailed::class);

    runSendJob($conversation->telegram_chat_id)->assertNotReleased();
    expect(sendMessageRequests())->toHaveCount(1);
})->with([
    'read timeout' => ['cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received'],
    'connection reset' => ['cURL error 56: Recv failure: Connection reset by peer'],
]);

it('marks the reply uncertain when Telegram says ok without a message', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok_without_result']);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::Uncertain)
        ->and($reply->telegram_message_id)->toBeNull()
        ->and(sendMessageRequests())->toHaveCount(1);
});

it('never calls Telegram again for a pending reply whose attempt date is set, and goes on with the next one', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $crashed = pendingReplyIn($conversation, 'Interrompue');
    $crashed->forceFill(['send_attempted_at' => now()->subMinute()])->save();
    $next = pendingReplyIn($conversation, 'Suivante');

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertNothingSent();
    expect($crashed->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($crashed->fresh()->send_failure)->toBe(SendFailure::Uncertain)
        ->and($next->fresh()->send_status)->toBe(SendStatus::Pending);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['text'] === 'Suivante');
    expect($next->fresh()->send_status)->toBe(SendStatus::Sent);
});

it('sends two replies of one chat in the order they were recorded', function () {
    fakeTelegram(['sendMessage' => ['sendMessage.ok', 'sendMessage.ok_556']]);
    $conversation = outboundConversation();
    $first = pendingReplyIn($conversation, 'Premier');
    $second = pendingReplyIn($conversation, 'Second');

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);
    runSendJob($conversation->telegram_chat_id)->assertReleased(0);
    runSendJob($conversation->telegram_chat_id)->assertNotReleased();

    Http::assertSentInOrder([
        fn (Request $request): bool => $request['text'] === 'Premier',
        fn (Request $request): bool => $request['text'] === 'Second',
    ]);
    expect($first->fresh()->telegram_message_id)->toBe(555)
        ->and($second->fresh()->telegram_message_id)->toBe(556)
        ->and(sendMessageRequests())->toHaveCount(2);
});

it('does not start the second reply while the first one waits for a retry', function () {
    $this->freezeTime();
    fakeTelegram(['sendMessage' => ['sendMessage.server_error', 'sendMessage.ok', 'sendMessage.ok_556']]);
    $conversation = outboundConversation();
    $first = pendingReplyIn($conversation, 'Premier');
    $second = pendingReplyIn($conversation, 'Second');

    runSendJob($conversation->telegram_chat_id)->assertReleased(5);
    runSendJob($conversation->telegram_chat_id)->assertReleased(5);

    expect(sendMessageRequests())->toHaveCount(1)->and($second->fresh()->send_attempted_at)->toBeNull();

    $this->travel(5)->seconds();
    runSendJob($conversation->telegram_chat_id);
    runSendJob($conversation->telegram_chat_id);

    Http::assertSentInOrder([
        fn (Request $request): bool => $request['text'] === 'Premier',
        fn (Request $request): bool => $request['text'] === 'Premier',
        fn (Request $request): bool => $request['text'] === 'Second',
    ]);
    expect($first->fresh()->send_status)->toBe(SendStatus::Sent)->and($second->fresh()->send_status)->toBe(SendStatus::Sent);
});

it('releases itself for 2 seconds when the chat lock is held, then sends exactly once per reply', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $chatId = $conversation->telegram_chat_id;

    $lock = Cache::lock(SendPendingMessages::lockKey($chatId), 60);
    expect($lock->get())->toBeTrue();

    runSendJob($chatId)->assertReleased(2);
    Http::assertNothingSent();
    expect($reply->fresh()->send_status)->toBe(SendStatus::Pending);

    $lock->release();
    runSendJob($chatId);
    runSendJob($chatId)->assertNotReleased();

    Http::assertSentCount(1);
    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent);
});

it('sends a pending reply once even when two jobs of the chat run', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id);
    runSendJob($conversation->telegram_chat_id);

    Http::assertSentCount(1);
});

it('never sends an internal note, even when it is forced to pending', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $author = User::factory()->admin()->create();
    $note = Message::factory()->for($conversation)->internal($author)->create(['content' => 'Note secrète 9921']);
    $note->forceFill(['send_status' => SendStatus::Pending])->save();
    $reply = pendingReplyIn($conversation, 'Réponse visible');

    runSendJob($conversation->telegram_chat_id);
    runSendJob($conversation->telegram_chat_id);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['text'] === 'Réponse visible');
    Http::assertNotSent(fn (Request $request): bool => str_contains((string) $request->body(), '9921'));
    $note->refresh();
    expect($note->direction)->toBe(MessageDirection::Internal)
        ->and($note->send_status)->toBe(SendStatus::Pending)
        ->and($note->send_attempted_at)->toBeNull()
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Sent);
});

it('lets a customer quote the sent reply: the Telegram id is stored on the message', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id);

    expect(Message::query()
        ->where('conversation_id', $conversation->id)
        ->where('telegram_message_id', 555)
        ->value('id'))->toBe($reply->id);
});

it('keeps the retry counter out of the database', function () {
    expect(Schema::hasColumn('messages', 'retry_count'))->toBeFalse()
        ->and(Schema::hasColumn('messages', 'send_failure'))->toBeTrue();
});

it('uses a partial index for the pending outbound replies of a chat', function () {
    $definition = DB::selectOne("SELECT indexdef FROM pg_indexes WHERE indexname = 'messages_outbound_pending_index'")?->indexdef;

    expect($definition)->toContain('telegram_chat_id, id')->toContain('direction')->toContain('pending');
});

it('does not call Telegram when another worker claimed the reply between the read and the claim', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $raced = false;
    // Simule un second worker qui réserve la réponse juste après sa lecture.
    Message::retrieved(function (Message $message) use (&$raced): void {
        if (! $raced && $message->send_status === SendStatus::Pending && $message->send_attempted_at === null) {
            $raced = true;
            DB::table('messages')->where('id', $message->id)->update(['send_attempted_at' => now()]);
        }
    });

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertNothingSent();
    $reply->refresh();
    expect($raced)->toBeTrue()
        ->and($reply->send_status)->toBe(SendStatus::Pending)
        ->and($reply->send_attempted_at)->not->toBeNull();
});

it('marks the reply uncertain, with no resend, when Telegram answers 2xx with an unreadable body', function (string|array $body) {
    Http::fake(['api.telegram.org/*' => Http::response($body, 200)]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::Uncertain)
        ->and($reply->error_message)->toBeNull()
        ->and($reply->send_failure->notice(null))->toContain('vérifiez dans Telegram')
        ->and(sendMessageRequests())->toHaveCount(1);

    runSendJob($conversation->telegram_chat_id)->assertNotReleased();
    expect(sendMessageRequests())->toHaveCount(1);
})->with([
    'html' => ['<html>bad gateway</html>'],
    'json without ok' => [['description' => 'something']],
    'ok false without error_code' => [['ok' => false, 'description' => 'odd']],
]);

it('leaves a 4xx without a JSON body as a refusal', function () {
    Http::fake(['api.telegram.org/*' => Http::response('<html>nope</html>', 404)]);
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);

    runSendJob($conversation->telegram_chat_id);

    expect($reply->fresh()->send_failure)->toBe(SendFailure::Refused);
});

it('reads the bot token before claiming the reply', function () {
    Http::fake();
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    DB::table('telegram_bots')->update(['token_encrypted' => 'not-a-valid-payload']);

    expect(fn () => runSendJob($conversation->telegram_chat_id))->toThrow(SendFailed::class);

    Http::assertNothingSent();
    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Pending)->and($reply->send_attempted_at)->toBeNull();
});

it('fails the pending replies of the chat when the job is abandoned', function () {
    Event::fake([MessageSendFailed::class]);
    $conversation = outboundConversation();
    $started = pendingReplyIn($conversation, 'Commencée');
    $started->forceFill(['send_attempted_at' => now()])->save();
    $waiting = pendingReplyIn($conversation, 'En attente');
    $otherChat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $conversation->chat->telegram_bot_id, 'telegram_chat_id' => 5550002]);
    $otherReply = pendingReplyIn(ConversationFactory::new()->forChat($otherChat)->create(), 'Autre chat');

    (new SendPendingMessages($conversation->telegram_chat_id))->failed(new RuntimeException('boom'));

    expect($started->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($started->fresh()->send_failure)->toBe(SendFailure::Uncertain)
        ->and($waiting->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($waiting->fresh()->send_failure)->toBe(SendFailure::Unreachable)
        ->and($waiting->fresh()->error_message)->toBeNull()
        ->and($otherReply->fresh()->send_status)->toBe(SendStatus::Pending);
    Event::assertDispatchedTimes(MessageSendFailed::class, 2);
    // Le verrou du chat est rendu.
    expect(Cache::lock(SendPendingMessages::lockKey($conversation->telegram_chat_id), 60)->get())->toBeTrue();
});

it('leaves the replies of the chat alone when the job fails while another one is sending', function () {
    Event::fake([MessageSendFailed::class]);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $sending = pendingReplyIn($conversation, 'En cours d’envoi');
    $sending->forceFill(['send_attempted_at' => now()])->save();
    $waiting = pendingReplyIn($conversation, 'En attente');
    $lock = Cache::lock(SendPendingMessages::lockKey($conversation->telegram_chat_id), 90);
    expect($lock->get())->toBeTrue();

    (new SendPendingMessages($conversation->telegram_chat_id))->failed(new RuntimeException('boom'));

    expect($sending->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($waiting->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($lock->isOwnedByCurrentProcess())->toBeTrue();
    Event::assertNotDispatched(MessageSendFailed::class);
    Http::assertNothingSent();
});

it('fails the replies of the chat when the job times out while it still holds the chat lock', function () {
    Event::fake([MessageSendFailed::class]);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $sending = pendingReplyIn($conversation, 'En cours d’envoi');
    $sending->forceFill(['send_attempted_at' => now()])->save();
    $waiting = pendingReplyIn($conversation, 'En attente');
    $lock = Cache::lock(SendPendingMessages::lockKey($conversation->telegram_chat_id), 90);
    expect($lock->get())->toBeTrue();

    (new SendPendingMessages($conversation->telegram_chat_id))->failed(new TimeoutExceededException('timed out'));

    expect($sending->fresh()->send_failure)->toBe(SendFailure::Uncertain)
        ->and($waiting->fresh()->send_failure)->toBe(SendFailure::Unreachable)
        ->and($lock->isOwnedByCurrentProcess())->toBeTrue();
    Event::assertDispatchedTimes(MessageSendFailed::class, 2);
    Http::assertNothingSent();
});

it('starts a new budget of 3 retries when an unreachable reply is retried', function () {
    $this->freezeTime();
    fakeTelegram(['sendMessage' => 'sendMessage.server_error']);
    Queue::fake();
    $conversation = outboundConversation();
    $reply = pendingReplyIn($conversation);
    $chatId = $conversation->telegram_chat_id;
    $admin = User::factory()->admin()->create();

    foreach ([5, 30, 120, 0] as $delay) {
        runSendJob($chatId);
        $this->travel($delay)->seconds();
    }
    expect($reply->fresh()->send_failure)->toBe(SendFailure::Unreachable)->and(sendMessageRequests())->toHaveCount(4);

    app(RetryReply::class)->handle($admin, $reply);
    foreach ([5, 30, 120] as $delay) {
        runSendJob($chatId)->assertReleased($delay);
        $this->travel($delay)->seconds();
    }
    runSendJob($chatId);

    expect($reply->fresh()->send_failure)->toBe(SendFailure::Unreachable)
        ->and(sendMessageRequests())->toHaveCount(8);
});
