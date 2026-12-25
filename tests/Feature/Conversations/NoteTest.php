<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Events\NoteAdded;
use App\Domain\Messages\Models\Message;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Notes internes (F08, R09, R17, Q46, INV-2).
 */

it('records an internal note, pushes nothing and redirects to the thread', function () {
    Queue::fake();
    Event::fake([NoteAdded::class]);
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($agent);

    storeNote($conversation)->assertRedirect(route('conversations.show', $conversation));

    $note = Message::query()->sole();
    expect($note->conversation_id)->toBe($conversation->id)
        ->and($note->telegram_chat_id)->toBe($conversation->telegram_chat_id)
        ->and($note->direction)->toBe(MessageDirection::Internal)
        ->and($note->message_type)->toBe(MessageType::Text)
        ->and($note->content)->toBe('Client rappelé')
        ->and($note->sender_user_id)->toBe($agent->id)
        ->and($note->sender_participant_id)->toBeNull()
        ->and($note->send_status)->toBeNull()
        ->and($note->telegram_message_id)->toBeNull()
        ->and($note->telegram_date)->toBeNull()
        ->and($note->send_attempted_at)->toBeNull()
        ->and($note->reply_to_message_id)->toBeNull();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    Event::assertDispatched(NoteAdded::class, fn (NoteAdded $event): bool => $event->messageId === $note->id && $event->conversationId === $conversation->id);
});

it('ignores forged direction, send status and quote fields', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);
    $incoming = Message::factory()->for($conversation)->create(['telegram_message_id' => 42]);

    storeNote($conversation, [
        'content' => 'Note forgée',
        'direction' => 'outgoing',
        'send_status' => 'pending',
        'reply_to' => $incoming->id,
        'reply_to_message_id' => $incoming->id,
    ])->assertSessionHasNoErrors();

    $note = Message::query()->where('content', 'Note forgée')->sole();
    expect($note->direction)->toBe(MessageDirection::Internal)
        ->and($note->send_status)->toBeNull()
        ->and($note->reply_to_message_id)->toBeNull();
    Queue::assertNothingPushed();
});

it('refuses a blank or too long note and accepts exactly 4 096 characters', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    foreach ([
        ['', 'Saisissez une note.'],
        ["   \n ", 'Saisissez une note.'],
        [str_repeat('a', 4097), 'La note ne doit pas dépasser 4 096 caractères.'],
    ] as [$content, $error]) {
        storeNote($conversation, ['content' => $content])->assertSessionHasErrors(['content' => $error]);
        expect(Message::query()->count())->toBe(0)->and(ActivityLog::query()->count())->toBe(0);
    }

    storeNote($conversation, [])->assertSessionHasErrors(['content' => 'Saisissez une note.']);
    expect(Message::query()->count())->toBe(0);

    storeNote($conversation, ['content' => str_repeat('é', 4096)])->assertSessionHasNoErrors();
    expect(Message::query()->sole()->content)->toBe(str_repeat('é', 4096));
});

it('refuses a NUL byte or invalid UTF-8 as an input error, not a server error (E05-REQ-30)', function (string $content) {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeNote($data['conversations']['S-open'], ['content' => $content])
        ->assertStatus(302)
        ->assertSessionHasErrors(['content' => 'Saisissez une note.']);

    expect(Message::query()->count())->toBe(0)->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'nul byte' => ["Bonjour\0client"],
    'invalid utf-8' => ["Bonjour \xFF\xFE client"],
]);

it('leaves the conversation row alone: unread, last message date, status, priority and updated_at', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-closed'];
    $lastMessageAt = now()->subDay()->setTime(10, 0)->startOfMinute();
    $conversation->forceFill(['unread_count' => 2, 'last_message_at' => $lastMessageAt, 'priority' => ConversationPriority::High])->save();
    DB::table('conversations')->where('id', $conversation->id)->update(['updated_at' => $lastMessageAt]);
    $this->actingAs($data['users']['agent']);

    storeNote($conversation)->assertRedirect();

    $fresh = $conversation->fresh();
    expect($fresh->unread_count)->toBe(2)
        ->and($fresh->last_message_at?->toIso8601ZuluString())->toBe($lastMessageAt->toIso8601ZuluString())
        ->and($fresh->updated_at?->toIso8601ZuluString())->toBe($lastMessageAt->toIso8601ZuluString())
        ->and($fresh->status)->toBe(ConversationStatus::Closed)
        ->and($fresh->priority)->toBe(ConversationPriority::High);
});

it('follows the R17 matrix: 403 without the permission, 404 outside the perimeter', function (string $who, int $status) {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$who]);

    storeNote($data['conversations']['S-open'])->assertStatus($status);

    expect(Message::query()->count())->toBe($status === 302 ? 1 : 0)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 1 : 0);
    Queue::assertNothingPushed();
})->with('note roles');

it('answers 404 to an agent outside the perimeter and stores nothing', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeNote($data['conversations']['L-free'])->assertNotFound();
    $this->post('/conversations/999999/notes', ['content' => 'x'])->assertNotFound();

    expect(Message::query()->count())->toBe(0)->and(ActivityLog::query()->count())->toBe(0);
});

it('refuses an anonymous visitor', function () {
    $data = conversationPerimeter();

    storeNote($data['conversations']['S-open'])->assertRedirect(route('login'));
    expect(Message::query()->count())->toBe(0);
});

it('keeps the note route behind the conversations and notes permissions', function () {
    $route = app('router')->getRoutes()->getByName('conversations.notes.store');

    expect($route->gatherMiddleware())->toContain('can:conversations.view', 'can:notes.create')
        ->and($route->methods())->toBe(['POST']);
});

it('stores the note through the sync queue without any Telegram call', function () {
    // File `sync`, `Http::preventStrayRequests()` actif, aucune méthode simulée :
    // un appel Telegram ferait échouer la requête.
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    storeNote($conversation)->assertRedirect();

    expect(Message::query()->sole()->content)->toBe('Client rappelé');
    Http::assertNothingSent();
});

it('gives the send job nothing to send when a chat holds only a note', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $this->actingAs(User::factory()->admin()->create());

    storeNote($conversation, ['content' => 'Note seule'])->assertRedirect();
    $job = runSendJob($conversation->telegram_chat_id);

    Http::assertNothingSent();
    $job->assertNotReleased();
    $note = Message::query()->sole();
    expect($note->content)->toBe('Note seule')->and($note->send_status)->toBeNull()->and($note->send_attempted_at)->toBeNull();
});

it('sends replies in order and never a note in between', function () {
    fakeTelegram(['sendMessage' => ['sendMessage.ok', 'sendMessage.ok_556']]);
    $conversation = outboundConversation();
    $this->actingAs(User::factory()->admin()->create());

    storeReply($conversation, ['content' => 'R1'])->assertRedirect();
    storeNote($conversation, ['content' => 'N1 secret'])->assertRedirect();
    storeReply($conversation, ['content' => 'R2'])->assertRedirect();
    storeNote($conversation, ['content' => 'N2 secret'])->assertRedirect();

    $texts = [];
    Http::assertSentCount(2);
    Http::assertSent(function ($request) use (&$texts): bool {
        $texts[] = $request['text'];
        expect((string) $request->body())->not->toContain('secret');

        return true;
    });
    expect($texts)->toBe(['R1', 'R2']);
    $notes = Message::query()->where('direction', MessageDirection::Internal)->get();
    expect($notes)->toHaveCount(2)
        ->and($notes->pluck('send_status')->filter()->all())->toBe([])
        ->and($notes->pluck('telegram_message_id')->filter()->all())->toBe([]);
});

it('writes message.note_added with the author and the conversation, never the text', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($agent);

    storeNote($conversation, ['content' => 'Client rappelé'])->assertRedirect();

    $note = Message::query()->sole();
    $log = ActivityLog::query()->sole();
    expect($log->user_id)->toBe($agent->id)
        ->and($log->action)->toBe('message.note_added')
        ->and($log->subject_type)->toBe('message')
        ->and($log->subject_id)->toBe($note->id)
        ->and($log->details)->toBe(['conversation_id' => $conversation->id])
        ->and(json_encode(ActivityLog::query()->pluck('details')))->not->toContain('Client rappelé');
});

it('rolls back the note when the history cannot be written', function () {
    Queue::fake();
    Event::fake([NoteAdded::class]);
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeNote($data['conversations']['S-open'])->assertStatus(500);

    expect(Message::query()->count())->toBe(0);
    Event::assertNotDispatched(NoteAdded::class);
});

it('shows the note in the thread props as internal, never quotable, with no send status', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    storeNote($conversation)->assertRedirect();

    $thread = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages');
    expect($thread)->toHaveCount(1)
        ->and($thread[0]['direction'])->toBe('internal')
        ->and($thread[0]['content'])->toBe('Client rappelé')
        ->and($thread[0]['sendStatus'])->toBeNull()
        ->and($thread[0]['quotable'])->toBeFalse();
});

it('never logs the note text', function () {
    Queue::fake();
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn ($event) => $logs->append($event));
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeNote($data['conversations']['S-open'], ['content' => 'Secret 4417'])->assertRedirect();

    $logged = collect($logs)->map(fn ($log): string => $log->message.json_encode($log->context))->implode("\n");
    expect($logged)->not->toContain('4417');
});

it('refuses a note that carries a file, whatever the field, and stores nothing', function (array $files) {
    Queue::fake();
    Http::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeNote($data['conversations']['S-open'], ['content' => 'Note', ...$files])
        ->assertSessionHasErrors(['file' => 'Une note ne peut pas porter de fichier.']);

    expect(Message::query()->count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with([
    'file' => [fn () => ['file' => uploadedFixture('facture.pdf')]],
    'another field' => [fn () => ['piece' => uploadedFixture('facture.pdf')]],
]);
