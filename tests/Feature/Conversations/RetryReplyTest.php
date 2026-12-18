<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * « Réessayer » (F07, R10, Q41 §1, Q45) : même message, remis en attente.
 */
function failedReply(Conversation $conversation, User $author, SendFailure $failure = SendFailure::BotBlocked): Message
{
    return Message::factory()->for($conversation)->outgoing($author)
        ->failed($failure, 'Forbidden: bot was blocked by the user')
        ->create(['content' => 'Texte à relancer', 'created_at' => now()->subHour()]);
}

function retryReply(Conversation $conversation, Message $message): TestResponse
{
    return test()->post(route('conversations.replies.retry', [$conversation, $message]));
}

it('puts the same failed reply back to pending and pushes one job', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $message = failedReply($conversation, $agent);
    $original = $message->fresh();
    $this->actingAs($data['users']['supervisor']);

    retryReply($conversation, $message)->assertRedirect(route('conversations.show', $conversation));

    $after = $message->fresh();
    expect($after->id)->toBe($original->id)
        ->and($after->send_status)->toBe(SendStatus::Pending)
        ->and($after->send_attempted_at)->toBeNull()
        ->and($after->error_message)->toBeNull()
        ->and($after->send_failure)->toBeNull()
        ->and($after->content)->toBe('Texte à relancer')
        ->and($after->sender_user_id)->toBe($agent->id)
        ->and($after->created_at->toIso8601ZuluString())->toBe($original->created_at->toIso8601ZuluString())
        ->and(Message::query()->count())->toBe(1);

    Queue::assertPushed(SendPendingMessages::class, 1);
    Queue::assertPushedOn('telegram-outbound', SendPendingMessages::class, fn (SendPendingMessages $job): bool => $job->chatId === $conversation->telegram_chat_id);
    Http::assertNothingSent();
});

it('writes message.retried to the history, with the author and no text', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $message = failedReply($conversation, $data['users']['agent']);
    $this->actingAs($data['users']['supervisor']);

    retryReply($conversation, $message)->assertRedirect();

    $log = ActivityLog::query()->sole();
    expect($log->user_id)->toBe($data['users']['supervisor']->id)
        ->and($log->action)->toBe('message.retried')
        ->and($log->subject_type)->toBe('message')
        ->and($log->subject_id)->toBe($message->id)
        ->and($log->details)->toBe(['conversation_id' => $conversation->id]);
});

it('records message.sent then message.retried, in that order, for one reply', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    storeReply($conversation)->assertRedirect();
    $message = Message::query()->sole();
    $message->forceFill(['send_status' => SendStatus::Failed, 'send_failure' => SendFailure::Unreachable, 'error_message' => 'Internal Server Error'])->save();
    retryReply($conversation, $message)->assertRedirect();

    expect(ActivityLog::query()->orderBy('id')->pluck('action')->all())->toBe(['message.sent', 'message.retried']);
});

it('follows the R17 matrix on retry', function (string $who, int $status) {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $message = failedReply($conversation, $data['users']['agent']);
    $this->actingAs($data['users'][$who]);

    retryReply($conversation, $message)->assertStatus($status);

    if ($status === 302) {
        expect($message->fresh()->send_status)->toBe(SendStatus::Pending)->and(ActivityLog::query()->count())->toBe(1);
        Queue::assertPushed(SendPendingMessages::class, 1);
    } else {
        expect($message->fresh()->send_status)->toBe(SendStatus::Failed)->and(ActivityLog::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    }
})->with('reply roles');

it('answers 404 to an agent outside the perimeter and leaves the reply untouched', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['L-free'];
    $message = failedReply($conversation, $data['users']['admin']);
    $this->actingAs($data['users']['agent']);

    retryReply($conversation, $message)->assertNotFound();

    expect($message->fresh()->send_status)->toBe(SendStatus::Failed)->and(ActivityLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses to retry a reply that is not failed any more', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    foreach ([
        Message::factory()->for($conversation)->outgoing($agent)->create(['telegram_message_id' => 61]),
        Message::factory()->for($conversation)->outgoing($agent)->pending()->create(),
    ] as $message) {
        $before = $message->fresh()->toArray();

        retryReply($conversation, $message)->assertSessionHasErrors(['message' => "Cette réponse n'est plus en échec."]);

        expect($message->fresh()->toArray())->toBe($before);
    }

    expect(ActivityLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('answers 404 for an incoming message, a note and a message of another conversation', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    $incoming = Message::factory()->for($conversation)->create(['telegram_message_id' => 8]);
    $note = Message::factory()->for($conversation)->internal($agent)->create();
    $foreign = failedReply($data['conversations']['S-closed'], $agent);

    foreach ([$incoming, $note, $foreign] as $message) {
        retryReply($conversation, $message)->assertNotFound();
    }

    expect($foreign->fresh()->send_status)->toBe(SendStatus::Failed)->and(ActivityLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('retries an uncertain reply only on an explicit request, never twice in a row', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $message = failedReply($conversation, $data['users']['agent'], SendFailure::Uncertain);
    $this->actingAs($data['users']['agent']);

    retryReply($conversation, $message)->assertRedirect();
    retryReply($conversation, $message)->assertSessionHasErrors(['message' => "Cette réponse n'est plus en échec."]);

    expect(ActivityLog::query()->count())->toBe(1);
    Queue::assertPushed(SendPendingMessages::class, 1);
});

it('marks the reply failed again when the retry cannot be queued', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $message = failedReply($conversation, $data['users']['agent']);
    $this->actingAs($data['users']['agent']);
    $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('redis down'));

    retryReply($conversation, $message)->assertRedirect();

    $after = $message->fresh();
    expect($after->send_status)->toBe(SendStatus::Failed)
        ->and($after->send_failure)->toBe(SendFailure::Unreachable)
        ->and($after->content)->toBe('Texte à relancer')
        ->and(ActivityLog::query()->count())->toBe(1);
});
