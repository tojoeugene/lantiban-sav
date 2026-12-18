<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Enregistrement d'une réponse (F07, R10, R17, Q41, Q45).
 */

it('records a pending reply, pushes one job on the outbound queue and redirects to the thread', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $conversation = $data['conversations']['S-open'];
    $conversation->update(['unread_count' => 3]);
    $this->actingAs($agent);

    storeReply($conversation)->assertRedirect(route('conversations.show', $conversation));

    $message = Message::query()->sole();
    expect($message->conversation_id)->toBe($conversation->id)
        ->and($message->telegram_chat_id)->toBe($conversation->telegram_chat_id)
        ->and($message->direction)->toBe(MessageDirection::Outgoing)
        ->and($message->message_type)->toBe(MessageType::Text)
        ->and($message->content)->toBe('Bonjour')
        ->and($message->sender_user_id)->toBe($agent->id)
        ->and($message->sender_participant_id)->toBeNull()
        ->and($message->send_status)->toBe(SendStatus::Pending)
        ->and($message->telegram_message_id)->toBeNull()
        ->and($message->telegram_date)->toBeNull()
        ->and($message->send_attempted_at)->toBeNull()
        ->and($message->reply_to_message_id)->toBeNull()
        ->and($conversation->fresh()->unread_count)->toBe(0);

    Queue::assertPushed(SendPendingMessages::class, 1);
    Queue::assertPushedOn('telegram-outbound', SendPendingMessages::class, fn (SendPendingMessages $job): bool => $job->chatId === $conversation->telegram_chat_id);
    Http::assertNothingSent();
});

it('sends the reply to Telegram and shows it as sent on the next visit', function () {
    // File `sync` des tests : le job part dans la requête.
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    storeReply($conversation)->assertRedirect();

    $message = Message::query()->sole();
    expect($message->send_status)->toBe(SendStatus::Sent)
        ->and($message->telegram_message_id)->toBe(555);

    $thread = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages');
    expect($thread)->toHaveCount(1)
        ->and($thread[0]['id'])->toBe($message->id)
        ->and($thread[0]['sendStatus'])->toBe('sent')
        ->and($thread[0]['sendError'])->toBeNull()
        ->and($thread[0]['quotable'])->toBeTrue();
});

it('rolls back the message, the unread reset and the job when the history cannot be written', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $conversation->update(['unread_count' => 3]);
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeReply($conversation)->assertStatus(500);

    expect(Message::query()->count())->toBe(0)
        ->and($conversation->fresh()->unread_count)->toBe(3);
    Queue::assertNothingPushed();
});

it('follows the R17 matrix: 403 without the permission, 404 outside the perimeter', function (string $who, int $status) {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$who]);

    storeReply($data['conversations']['S-open'])->assertStatus($status);

    if ($status === 302) {
        expect(Message::query()->count())->toBe(1)->and(ActivityLog::query()->count())->toBe(1);
        Queue::assertPushed(SendPendingMessages::class, 1);
    } else {
        expect(Message::query()->count())->toBe(0)->and(ActivityLog::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    }
})->with('reply roles');

it('answers 404 to an agent outside the perimeter and stores nothing', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeReply($data['conversations']['L-free'])->assertNotFound();
    storeReply($data['conversations']['N-none'])->assertNotFound();

    expect(Message::query()->count())->toBe(0)->and(ActivityLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('checks the permission before the perimeter: an observer gets 403 even outside the perimeter', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['observer']);

    storeReply($data['conversations']['L-free'])->assertForbidden();
});

it('refuses an anonymous visitor', function () {
    $data = conversationPerimeter();

    storeReply($data['conversations']['S-open'])->assertRedirect(route('login'));
    expect(Message::query()->count())->toBe(0);
});

it('refuses a blank or too long reply and accepts exactly 4 096 characters', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    foreach ([
        ['', 'Saisissez une réponse.'],
        ["   \n ", 'Saisissez une réponse.'],
        [str_repeat('a', 4097), 'La réponse ne doit pas dépasser 4 096 caractères.'],
    ] as [$content, $error]) {
        storeReply($conversation, ['content' => $content])->assertSessionHasErrors(['content' => $error]);
        expect(Message::query()->count())->toBe(0);
    }
    Queue::assertNothingPushed();

    storeReply($conversation, ['content' => str_repeat('é', 4096)])->assertSessionHasNoErrors();
    expect(Message::query()->sole()->content)->toBe(str_repeat('é', 4096));
});

it('refuses a missing content field', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeReply($data['conversations']['S-open'], [])->assertSessionHasErrors(['content' => 'Saisissez une réponse.']);
});

it('stores the quoted message when it carries a Telegram id in this conversation', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);
    $incoming = Message::factory()->for($conversation)->create(['telegram_message_id' => 42]);

    storeReply($conversation, ['content' => 'Bonjour', 'reply_to' => $incoming->id])->assertSessionHasNoErrors();

    expect(Message::query()->where('direction', MessageDirection::Outgoing)->sole()->reply_to_message_id)->toBe($incoming->id);
});

it('can quote a sent reply but refuses a note, a pending reply, a foreign message and garbage', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    $sent = Message::factory()->for($conversation)->outgoing($agent)->create(['telegram_message_id' => 77]);
    $note = Message::factory()->for($conversation)->internal($agent)->create();
    $pending = Message::factory()->for($conversation)->outgoing($agent)->pending()->create();
    $foreign = Message::factory()->for($data['conversations']['S-closed'])->create(['telegram_message_id' => 99]);

    storeReply($conversation, ['content' => 'Citation', 'reply_to' => $sent->id])->assertSessionHasNoErrors();
    expect(Message::query()->where('content', 'Citation')->sole()->reply_to_message_id)->toBe($sent->id);

    $before = Message::query()->count();
    foreach ([$note->id, $pending->id, $foreign->id, 'abc', 999999] as $quoted) {
        storeReply($conversation, ['content' => 'Refusée', 'reply_to' => $quoted])
            ->assertSessionHasErrors(['reply_to' => 'Ce message ne peut pas être cité.']);
    }
    expect(Message::query()->count())->toBe($before);
});

it('resets the unread count, moves the last message date and leaves a closed conversation closed', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-closed'];
    $conversation->forceFill([
        'unread_count' => 3,
        'last_message_at' => now()->subDay(),
        'priority' => ConversationPriority::High,
    ])->save();
    $this->actingAs($data['users']['agent']);

    storeReply($conversation)->assertRedirect();

    $reply = Message::query()->sole();
    $fresh = $conversation->fresh();
    expect($fresh->unread_count)->toBe(0)
        ->and($fresh->last_message_at?->toIso8601ZuluString('microsecond'))->toBe($reply->created_at->toIso8601ZuluString('microsecond'))
        ->and($fresh->status)->toBe(ConversationStatus::Closed)
        ->and($fresh->priority)->toBe(ConversationPriority::High);
});

it('writes message.sent with the author and the conversation, never the text', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($agent);

    storeReply($conversation, ['content' => 'Texte confidentiel 7731'])->assertRedirect();

    $message = Message::query()->sole();
    $log = ActivityLog::query()->sole();
    expect($log->user_id)->toBe($agent->id)
        ->and($log->action)->toBe('message.sent')
        ->and($log->subject_type)->toBe('message')
        ->and($log->subject_id)->toBe($message->id)
        ->and($log->details)->toBe(['conversation_id' => $conversation->id])
        ->and($log->created_at->diffInSeconds(now(), true))->toBeLessThan(5)
        ->and(json_encode(DB::table('activity_logs')->first()))->not->toContain('7731');
});

it('exposes the send status, the error and quotable in the thread props', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    $incoming = Message::factory()->for($conversation)->create(['telegram_message_id' => 42, 'telegram_date' => now()->subMinutes(10)]);
    $sent = Message::factory()->for($conversation)->outgoing($agent)->create(['telegram_message_id' => 43, 'telegram_date' => now()->subMinutes(9)]);
    $pending = Message::factory()->for($conversation)->outgoing($agent)->pending()->create(['created_at' => now()->subMinutes(8)]);
    $blocked = Message::factory()->for($conversation)->outgoing($agent)->failed(SendFailure::BotBlocked, 'Forbidden: bot was blocked by the user')->create(['created_at' => now()->subMinutes(7)]);
    $refused = Message::factory()->for($conversation)->outgoing($agent)->failed(SendFailure::Refused, 'Bad Request: message text is empty')->create(['created_at' => now()->subMinutes(6)]);
    $unknown = Message::factory()->for($conversation)->outgoing($agent)->failed()->create(['created_at' => now()->subMinutes(5), 'send_failure' => null]);
    $note = Message::factory()->for($conversation)->internal($agent)->create(['created_at' => now()->subMinutes(4)]);

    $messages = collect(inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages'))->keyBy('id');

    expect($messages)->toHaveCount(7)
        ->and($messages[$incoming->id]['sendStatus'])->toBeNull()
        ->and($messages[$incoming->id]['sendError'])->toBeNull()
        ->and($messages[$incoming->id]['quotable'])->toBeTrue()
        ->and($messages[$sent->id]['sendStatus'])->toBe('sent')
        ->and($messages[$sent->id]['sendError'])->toBeNull()
        ->and($messages[$sent->id]['quotable'])->toBeTrue()
        ->and($messages[$pending->id]['sendStatus'])->toBe('pending')
        ->and($messages[$pending->id]['sendError'])->toBeNull()
        ->and($messages[$pending->id]['quotable'])->toBeFalse()
        ->and($messages[$blocked->id]['sendStatus'])->toBe('failed')
        ->and($messages[$blocked->id]['sendError'])->toBe('Le bot ne peut plus écrire dans cette discussion.')
        ->and($messages[$blocked->id]['quotable'])->toBeFalse()
        ->and($messages[$refused->id]['sendError'])->toBe("Telegram a refusé l'envoi : Bad Request: message text is empty")
        ->and($messages[$unknown->id]['sendError'])->toBe('Envoi incertain : vérifiez dans Telegram avant de réessayer')
        ->and($messages[$note->id]['sendStatus'])->toBeNull()
        ->and($messages[$note->id]['sendError'])->toBeNull()
        ->and($messages[$note->id]['quotable'])->toBeFalse();
});

it('never leaks the token or the Telegram ids through the thread props', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    Message::factory()->for($conversation)->outgoing($agent)->failed(SendFailure::Unreachable, 'Internal Server Error')->create();

    $json = inertiaGet(route('conversations.show', $conversation))->assertOk()->getContent();

    expect($json)->not->toContain('TEST-')->not->toContain('token')->not->toContain('send_attempted_at');
});

it('tells the detail whether the user may reply', function (string $who, bool $canReply) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$who]);

    $detail = inertiaGet(route('conversations.show', $data['conversations']['S-open']))->assertOk();

    expect($detail->json('props.conversation.can.reply'))->toBe($canReply);
})->with([
    'admin' => ['admin', true],
    'supervisor' => ['supervisor', true],
    'agent' => ['agent', true],
    'observer' => ['observer', false],
]);

it('keeps the reply routes behind the conversations and replies permissions only', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->keyBy(fn ($route) => $route->getName());

    foreach (['conversations.replies.store', 'conversations.replies.retry'] as $name) {
        expect($routes[$name]->gatherMiddleware())->toContain('can:conversations.view', 'can:messages.reply')
            ->and($routes[$name]->methods())->toBe(['POST']);
    }
});

it('keeps the recorded reply and marks it failed when the queue is down', function () {
    $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('redis down Texte perdu 5550001'));
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn ($event) => $logs->append($event));
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $conversation->update(['unread_count' => 3]);
    $this->actingAs($data['users']['agent']);

    storeReply($conversation, ['content' => 'Texte perdu 5550001'])->assertRedirect(route('conversations.show', $conversation));

    $message = Message::query()->sole();
    expect($message->content)->toBe('Texte perdu 5550001')
        ->and($message->send_status)->toBe(SendStatus::Failed)
        ->and($message->send_failure)->toBe(SendFailure::Unreachable)
        ->and($message->error_message)->toBeNull()
        ->and($conversation->fresh()->unread_count)->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(1);

    $props = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages.0');
    expect($props['sendStatus'])->toBe('failed')
        ->and($props['sendError'])->toBe('Telegram ne répond pas. Réessayez plus tard.');
    $logged = collect($logs)->map(fn ($log): string => $log->message.json_encode($log->context))->implode("\n");
    expect($logged)->not->toContain('Texte perdu')->not->toContain('5550001');
});
