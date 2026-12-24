<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Events\MessageSendFailed;
use App\Domain\Messages\Models\Message;
use App\Domain\Realtime\Enums\RealtimeEvent;
use App\Domain\Realtime\Events\ConversationUpdate;
use App\Domain\Realtime\Events\SessionTerminated;
use App\Domain\Telegram\Models\TelegramBot;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Database\Factories\AttachmentFactory;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * Événements temps réel (Q49 §2, §3, E03-REQ-57..60, INV-4) : le domaine
 * s'exécute pour de bon, seule la diffusion est interceptée.
 */

const RT_SECRET = 'realtime-secret-0123456789';

/**
 * Seule la diffusion est interceptée : le domaine et l'abonné s'exécutent.
 */
function fakeBroadcasts(): void
{
    Event::fake([ConversationUpdate::class, SessionTerminated::class]);
}

/**
 * Mises à jour diffusées, dans l'ordre, sous la forme `[type, id, conversationId, canaux préfixés]`.
 *
 * @return list<array{0: string, 1: int, 2: int, 3: list<string>}>
 */
function broadcastUpdates(): array
{
    return Event::dispatched(ConversationUpdate::class)
        ->map(fn (array $pair): array => [
            $pair[0]->broadcastAs(),
            $pair[0]->broadcastWith()['id'],
            $pair[0]->broadcastWith()['conversationId'],
            array_map(fn ($channel): string => $channel->name, $pair[0]->broadcastOn()),
        ])
        ->values()
        ->all();
}

/**
 * Pièce jointe `pending` d'un message entrant de la conversation.
 *
 * @param  array<string, mixed>  $attributes
 */
function pendingAttachmentIn(Conversation $conversation, array $attributes = []): int
{
    $message = Message::factory()->for($conversation)->create();

    return AttachmentFactory::new()->pending()->create([
        'message_id' => $message->id,
        'telegram_file_id' => 'PHOTO-FILE-L',
        'original_name' => null,
        'mime_type' => null,
        'size' => null,
        ...$attributes,
    ])->id;
}

it('broadcasts an incoming message on the conversation and its team channels', function () {
    fakeBroadcasts();
    Queue::fake([FetchTelegramAttachment::class]);
    $data = conversationPerimeter();
    $support = $data['teams']['Support'];
    $bot = TelegramBot::factory()->create(['webhook_secret' => RT_SECRET, 'default_team_id' => $support->id]);

    receiveTelegramUpdate($bot, 'private_text', secret: RT_SECRET);

    $message = Message::query()->sole();
    $conversation = Conversation::query()->whereKey($message->conversation_id)->sole();
    expect($conversation->team_id)->toBe($support->id)
        ->and(broadcastUpdates())->toBe([
            ['message.received', $message->id, $conversation->id, ["private-conversation.{$conversation->id}", "private-team.{$support->id}.conversations"]],
        ]);
    Event::assertDispatched(ConversationUpdate::class, fn (ConversationUpdate $update): bool => $update->broadcastAs() === RealtimeEvent::MessageReceived->value
        && $update->broadcastWith() === ['type' => 'message.received', 'id' => $message->id, 'conversationId' => $conversation->id]);
});

it('adds the personal channel of the assigned agent', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $assigned = $data['conversations']['L-assigned'];
    $message = Message::factory()->for($assigned)->create();

    MessageReceived::dispatch($message->id, $assigned->id);

    expect(broadcastUpdates())->toBe([
        ['message.received', $message->id, $assigned->id, [
            "private-conversation.{$assigned->id}",
            "private-team.{$data['teams']['Logistique']->id}.conversations",
            "private-user.{$data['users']['agent']->id}",
        ]],
    ]);
});

it('drops the personal channel of an assignee who no longer sees the conversation (Q60 §7)', function (string $who) {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $assignee = $who === 'intervenant'
        ? $data['users']['intervenant']
        : tap($data['users']['agent'])->forceFill(['is_active' => false]);
    $assignee->save();
    $conversation->forceFill(['assigned_user_id' => $assignee->id])->save();
    $message = Message::factory()->for($conversation)->create();

    MessageReceived::dispatch($message->id, $conversation->id);

    expect(broadcastUpdates())->toBe([['message.received', $message->id, $conversation->id, [
        "private-conversation.{$conversation->id}",
        "private-team.{$data['teams']['Support']->id}.conversations",
    ]]]);
})->with(['intervenant', 'deactivated agent']);

it('keeps the conversation and team signals when the assignee check fails, and logs only ids', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $conversation->forceFill(['assigned_user_id' => $agent->id])->save();
    $message = Message::factory()->for($conversation)->create();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged): void {
        $logged[] = $log;
    });
    // La lecture du compte affecté échoue, avec une adresse signée dans le message.
    User::retrieved(function (): never {
        throw new RuntimeException('http://db/?auth_signature=SIG');
    });

    MessageReceived::dispatch($message->id, $conversation->id);

    expect(broadcastUpdates())->toBe([['message.received', $message->id, $conversation->id, [
        "private-conversation.{$conversation->id}",
        "private-team.{$data['teams']['Support']->id}.conversations",
    ]]])
        ->and($logged)->toHaveCount(1)
        ->and($logged[0]->message)->toBe('Realtime assignee check failed')
        ->and($logged[0]->context)->toBe(['conversation_id' => $conversation->id, 'user_id' => $agent->id]);
});

it('sends a conversation without a team to the unrouted channel instead of a team channel', function () {
    fakeBroadcasts();
    $none = conversationPerimeter()['conversations']['N-none'];
    $message = Message::factory()->for($none)->create();

    MessageReceived::dispatch($message->id, $none->id);

    expect(broadcastUpdates())->toBe([['message.received', $message->id, $none->id, ["private-conversation.{$none->id}", 'private-conversations.unrouted']]]);
});

it('ignores an event whose conversation no longer exists', function () {
    fakeBroadcasts();
    MessageReceived::dispatch(1, 999999);

    Event::assertNotDispatched(ConversationUpdate::class);
});

it('broadcasts a confirmed send on the conversation and team, a failed one on the conversation only', function () {
    fakeBroadcasts();
    fakeTelegram(['sendMessage' => ['sendMessage.ok', 'sendMessage.bad_request']]);
    $data = conversationPerimeter();
    $conversation = outboundConversation();
    $conversation->update(['team_id' => $data['teams']['Support']->id]);
    $author = $data['users']['agent'];
    $first = Message::factory()->for($conversation)->outgoing($author)->pending()->create();

    runSendJob($conversation->telegram_chat_id);
    $second = Message::factory()->for($conversation)->outgoing($author)->pending()->create();
    runSendJob($conversation->telegram_chat_id);

    expect($first->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and($second->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and(broadcastUpdates())->toBe([
            ['message.send_confirmed', $first->id, $conversation->id, ["private-conversation.{$conversation->id}", "private-team.{$data['teams']['Support']->id}.conversations"]],
            ['message.send_failed', $second->id, $conversation->id, ["private-conversation.{$conversation->id}"]],
        ]);
});

it('broadcasts a colleague note, priority and status changes on the conversation and team', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $channels = ["private-conversation.{$conversation->id}", "private-team.{$data['teams']['Support']->id}.conversations"];
    $this->actingAs($data['users']['agent']);

    storeNote($conversation)->assertRedirect();
    $noteId = Message::query()->sole()->id;
    putPriority($conversation, 'high')->assertRedirect();
    putStatus($conversation, 'closed')->assertRedirect();
    putStatus($conversation, 'open')->assertRedirect();

    expect(broadcastUpdates())->toBe([
        ['message.note_added', $noteId, $conversation->id, $channels],
        ['conversation.priority_changed', $conversation->id, $conversation->id, $channels],
        ['conversation.closed', $conversation->id, $conversation->id, $channels],
        ['conversation.reopened', $conversation->id, $conversation->id, $channels],
    ]);
});

it('broadcasts nothing when a change does not change anything', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    putPriority($data['conversations']['S-open'], ConversationPriority::Normal->value)->assertRedirect();

    Event::assertNotDispatched(ConversationUpdate::class);
});

it('broadcasts a fetched, a too big and a failed file on the conversation only', function () {
    fakeBroadcasts();
    config(['queue.default' => 'database']);
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];

    // Récupérée, puis (taille annoncée) trop grosse sans appel, puis trois erreurs de getFile.
    fakeTelegram(['getFile' => ['getFile.pixel', 'getFile.server_error']]);
    fakeTelegramFile(['pixel.png']);
    $stored = pendingAttachmentIn($conversation);
    runFetchJob($stored);

    $tooLarge = pendingAttachmentIn($conversation, ['size' => 26_214_400]);
    runFetchJob($tooLarge);

    $failed = pendingAttachmentIn($conversation);
    FetchTelegramAttachment::dispatch($failed);
    runWorkerThreeTimes('default');

    $channels = ["private-conversation.{$conversation->id}"];
    expect(broadcastUpdates())->toBe([
        ['attachment.stored', $stored, $conversation->id, $channels],
        ['attachment.failed', $tooLarge, $conversation->id, $channels],
        ['attachment.failed', $failed, $conversation->id, $channels],
    ]);
});

it('sends only ids and the event name, never a text, a name, a file or a token', function () {
    fakeBroadcasts();
    Queue::fake([FetchTelegramAttachment::class]);
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $token = '7100000009:TEST-rt-secret';
    $data = conversationPerimeter();
    $support = $data['teams']['Support'];
    $bot = TelegramBot::factory()->create([
        'webhook_secret' => RT_SECRET,
        'default_team_id' => $support->id,
        'token_encrypted' => $token,
    ]);
    $this->actingAs($data['users']['agent']);

    receiveTelegramUpdate($bot, 'private_text', function (array $update): array {
        $update['message']['text'] = 'Texte secret';
        $update['message']['from']['first_name'] = 'Nom Secret';
        $update['message']['chat']['first_name'] = 'Nom Secret';

        return $update;
    }, RT_SECRET);
    $conversation = Conversation::query()->whereHas('chat', fn ($query) => $query->where('telegram_bot_id', $bot->id))->sole();
    $conversation->update(['assigned_user_id' => $data['users']['agent']->id]);

    storeReply($conversation, ['content' => 'Texte secret'])->assertRedirect();
    storeNote($conversation, ['content' => 'Texte secret'])->assertRedirect();
    putPriority($conversation, 'high')->assertRedirect();
    putStatus($conversation, 'closed')->assertRedirect();
    putStatus($conversation, 'open')->assertRedirect();
    fakeTelegram(['getFile' => 'getFile.pixel']);
    fakeTelegramFile(['pixel.png']);
    runFetchJob(pendingAttachmentIn($conversation, ['original_name' => 'secret-nom.pdf']));
    runFetchJob(pendingAttachmentIn($conversation, ['original_name' => 'secret-nom.pdf', 'size' => 26_214_400]));

    $updates = Event::dispatched(ConversationUpdate::class);
    expect($updates->count())->toBeGreaterThanOrEqual(7);

    foreach ($updates as [$update]) {
        $payload = $update->broadcastWith();
        $channels = array_map(fn ($channel): string => $channel->name, $update->broadcastOn());

        expect(array_keys($payload))->toBe(['type', 'id', 'conversationId'])
            ->and($payload['id'])->toBeInt()
            ->and($payload['conversationId'])->toBeInt()
            ->and(RealtimeEvent::tryFrom($payload['type']))->not->toBeNull();

        $json = json_encode([$payload, $channels, $update->broadcastAs()]);
        foreach (['Texte secret', 'Nom Secret', 'secret-nom', $token, 'TEST-rt-secret'] as $secret) {
            expect($json)->not->toContain($secret);
        }
    }
});

it('records no note and broadcasts nothing when the transaction rolls back', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeNote($data['conversations']['S-open'])->assertStatus(500);

    expect(Message::query()->count())->toBe(0);
    Event::assertNotDispatched(ConversationUpdate::class);
});

it('keeps the action and the confirmed send when Reverb is down, and logs only the event and ids', function () {
    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request): never
        {
            throw new BroadcastException('unused');
        }

        public function validAuthenticationResponse($request, $result): never
        {
            throw new BroadcastException('unused');
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('http://reverb/apps/x?auth_signature=SIG');
        }
    });
    config(['broadcasting.default' => 'failing', 'broadcasting.connections.failing' => ['driver' => 'failing']]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged): void {
        $logged[] = $log;
    });
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    storeNote($conversation)->assertRedirect();
    $reply = Message::factory()->for($conversation)->outgoing($data['users']['agent'])->pending()->create();
    runSendJob($conversation->telegram_chat_id);

    $warnings = array_values(array_filter($logged, fn (MessageLogged $log): bool => $log->message === 'Realtime broadcast failed'));
    $note = Message::query()->where('direction', 'internal')->sole();
    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)
        ->and($warnings)->toHaveCount(2)
        ->and($warnings[0]->level)->toBe('warning')
        ->and($warnings[0]->context)->toBe(['event' => 'message.note_added', 'id' => $note->id, 'conversation_id' => $conversation->id])
        ->and($warnings[1]->context)->toBe(['event' => 'message.send_confirmed', 'id' => $reply->id, 'conversation_id' => $conversation->id])
        ->and(json_encode(array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $logged)))->not->toContain('SIG');
});

it('keeps a conversation without a team on its own channel for events that are not list events', function () {
    fakeBroadcasts();
    $none = conversationPerimeter()['conversations']['N-none'];
    $message = Message::factory()->for($none)->create();

    MessageSendFailed::dispatch($message->id, $none->id);

    expect(broadcastUpdates())->toBe([['message.send_failed', $message->id, $none->id, ["private-conversation.{$none->id}"]]]);
});

it('never throws into the action when the conversation lookup itself fails', function () {
    fakeBroadcasts();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged): void {
        $logged[] = $log;
    });
    $message = Message::factory()->for($conversation)->create();
    // La recherche de la conversation par l'abonné échoue, avec une adresse signée dans le message.
    Conversation::retrieved(function (): never {
        throw new RuntimeException('http://db/?auth_signature=SIG');
    });

    MessageReceived::dispatch($message->id, $conversation->id);

    $warnings = array_values(array_filter($logged, fn (MessageLogged $log): bool => $log->message === 'Realtime broadcast failed'));
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['event' => 'message.received', 'id' => $message->id, 'conversation_id' => $conversation->id])
        ->and(json_encode($warnings[0]->context))->not->toContain('SIG');
    Event::assertNotDispatched(ConversationUpdate::class);
});
