<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Mentions\Actions\TelegramEntities;
use App\Domain\Messages\Actions\RetryReply;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Envoi d'une réponse avec mention (E05-REQ-31 à 35, Q65, Q75), de la saisie à
 * `sendMessage`, `sendPhoto` ou `sendDocument`. Fixture `mentionGroup()`.
 */

beforeEach(function () {
    Storage::fake('attachments');
    Queue::fake();
    $this->data = mentionGroup();
    $this->conversation = $this->data['conversation'];
    $this->andry = $this->data['andry'];
    $this->actingAs($this->data['agent']);
});

/** Poste une réponse qui mentionne Andry et la retourne. */
function replyMentioningAndry(string $text = 'Bonjour Andry'): Message
{
    storeReply(test()->conversation, ['content' => $text, 'mentions' => [participantEntry(test()->andry, $text, 'Andry')]])
        ->assertSessionHasNoErrors();

    return Message::query()->latest('id')->firstOrFail();
}

/** Corps des appels `sendMessage`, dans l'ordre. */
function sentTexts(): array
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'))
        ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
}

function andryEntity(int $offset): array
{
    return ['type' => 'text_mention', 'offset' => $offset, 'length' => 5, 'user' => ['id' => 810002, 'is_bot' => false, 'first_name' => 'Andry']];
}

it('sends a text_mention with UTF-16 positions, refuses who left, and keeps the entity on retry (story 5.6)', function () {
    fakeTelegram(['sendMessage' => ['sendMessage.bad_request', 'sendMessage.ok']]);
    $text = "👨‍👩‍👧 Merci\nAndry";

    storeReply($this->conversation, ['content' => 'Zo', 'mentions' => [participantEntry($this->data['zo'], 'Zo', 'Zo')]])
        ->assertSessionHasErrors(['mentions' => 'Ce participant ne fait plus partie du groupe.']);
    expect(Message::query()->count())->toBe(0);

    $reply = replyMentioningAndry($text);
    expect($reply->send_status)->toBe(SendStatus::Pending);
    runSendJob($this->conversation->telegram_chat_id);
    expect($reply->refresh()->send_status)->toBe(SendStatus::Failed);

    $this->andry->update(['first_name' => 'Andrianina', 'username' => 'andry_new']);
    $this->andry->newQuery()->getConnection()->table('telegram_chat_members')
        ->where('telegram_participant_id', $this->andry->id)->update(['left_at' => now()]);

    app(RetryReply::class)->handle($this->data['agent'], $reply);
    expect($reply->refresh()->send_status)->toBe(SendStatus::Pending);
    $this->travel(1)->minutes();
    runSendJob($this->conversation->telegram_chat_id);

    $expected = ['chat_id' => -1001234, 'text' => $text, 'entities' => [andryEntity(15)]];
    expect(sentTexts())->toBe([$expected, $expected])
        ->and($reply->refresh()->send_status)->toBe(SendStatus::Sent);
});

it('sends no entity for a username mention (E05-REQ-33)', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $text = 'Bonjour @lova_tana';

    storeReply($this->conversation, ['content' => $text, 'mentions' => [participantEntry($this->data['lova'], $text, '@lova_tana')]])
        ->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect(storedParticipantMentions())->toBe([[810001, 8, 10]])
        ->and(sentTexts())->toBe([['chat_id' => -1001234, 'text' => $text]]);
});

it('sends a cleaned name as a text_mention, never as a username (E05-REQ-33)', function (?string $name, string $token) {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $member = addGroupMember($this->conversation, ['first_name' => $name, 'telegram_user_id' => 810020]);

    storeReply($this->conversation, ['content' => $token, 'mentions' => [participantEntry($member, $token, $token)]])
        ->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect(sentTexts()[0]['entities'])->toBe([
        ['type' => 'text_mention', 'offset' => 0, 'length' => strlen($token), 'user' => ['id' => 810020, 'is_bot' => false, 'first_name' => $token]],
    ]);
})->with([
    'another username' => ['@lova_tana', 'lova_tana'],
    'new line' => ["A\nB", 'A B'],
    'blank' => [' ', 'Participant'],
]);

it('sends the request as before without a mention (E05-REQ-31)', function (array $payload) {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);

    storeReply($this->conversation, ['content' => 'Bonjour Andry', ...$payload])->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect(sentTexts())->toBe([['chat_id' => -1001234, 'text' => 'Bonjour Andry']]);
})->with([
    'key absent' => [[]],
    'null' => [['mentions' => null]],
    'empty' => [['mentions' => []]],
]);

it('sends the topic, the quote and the entity together (E05-REQ-31)', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $this->conversation->chat->update(['is_forum' => true]);
    $this->conversation->forceFill(['telegram_message_thread_id' => 12])->save();
    $quoted = Message::factory()->for($this->conversation)->create(['telegram_message_id' => 42]);

    storeReply($this->conversation, [
        'content' => 'Andry',
        'reply_to' => $quoted->id,
        'mentions' => [participantEntry($this->andry, 'Andry', 'Andry')],
    ])->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect(sentTexts())->toBe([[
        'chat_id' => -1001234,
        'text' => 'Andry',
        'message_thread_id' => 12,
        'reply_parameters' => ['message_id' => 42, 'allow_sending_without_reply' => true],
        'entities' => [andryEntity(0)],
    ]]);
});

it('sends caption_entities as JSON with a file, at the exact position after CRLF (E05-REQ-31, 32)', function (string $fixture, string $method) {
    $uploads = captureUploads();
    fakeTelegram([$method => "{$method}.ok"]);
    $sent = "👍 Voici\nAndry";

    storeReply($this->conversation, [
        'content' => "👍 Voici\r\nAndry",
        'file' => uploadedFixture($fixture),
        'mentions' => [array_map(strval(...), participantEntry($this->andry, $sent, 'Andry'))],
    ])->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect($uploads)->toHaveCount(1)
        ->and($uploads[0]['method'])->toBe($method)
        ->and($uploads[0]['fields']['caption'])->toBe($sent)
        ->and(json_decode($uploads[0]['fields']['caption_entities'], true))->toBe([andryEntity(9)]);
})->with([
    'photo' => ['pixel.png', 'sendPhoto'],
    'document' => ['facture.pdf', 'sendDocument'],
]);

it('keeps the same entities after a rate limit or a temporary error (E05-REQ-35)', function (string $failure) {
    fakeTelegram(['sendMessage' => [$failure, 'sendMessage.ok']]);
    $reply = replyMentioningAndry();

    runSendJob($this->conversation->telegram_chat_id);
    expect($reply->refresh()->send_status)->toBe(SendStatus::Pending);
    $this->travel(5)->minutes();
    runSendJob($this->conversation->telegram_chat_id);

    expect(sentTexts())->toHaveCount(2)
        ->and(sentTexts()[1])->toBe(sentTexts()[0])
        ->and(sentTexts()[0]['entities'])->toBe([andryEntity(8)])
        ->and($reply->refresh()->send_status)->toBe(SendStatus::Sent);
})->with(['sendMessage.too_many_requests', 'sendMessage.server_error']);

it('carries no entity on a reply sent after a note with a mention (INV-2)', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $colleague = $this->data['agent']->replicate()->fill(['name' => 'Fanja', 'email' => 'fanja@example.test']);
    $colleague->save();
    $this->conversation->team->members()->attach($colleague);

    storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($colleague, '@Fanja')]])
        ->assertSessionHasNoErrors();
    storeReply($this->conversation)->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);

    expect(sentTexts())->toBe([['chat_id' => -1001234, 'text' => 'Bonjour']]);
});

it('does not claim the send when the entities cannot be built (INV-3)', function () {
    $reply = replyMentioningAndry();
    $this->mock(TelegramEntities::class)->shouldReceive('handle')->andThrow(new RuntimeException('boom'));

    expect(fn () => runSendJob($this->conversation->telegram_chat_id))->toThrow(Exception::class);

    expect($reply->refresh()->send_attempted_at)->toBeNull()->and($reply->send_status)->toBe(SendStatus::Pending);
    Http::assertNothingSent();
});

it('keeps the name, the text and the Telegram id out of logs, history, broadcasts and jobs (INV-4)', function (string $fixture) {
    fakeTelegram(['sendMessage' => $fixture]);
    $member = addGroupMember($this->conversation, ['first_name' => 'Zzyzx', 'telegram_user_id' => 909808707]);
    $logged = captureLogs();
    $broadcast = new ArrayObject;
    Event::listen('App\\Domain\\Realtime\\Events\\*', fn (string $name, array $payload) => $broadcast->append($payload));
    $text = 'Texte-distinctif Zzyzx';

    storeReply($this->conversation, ['content' => $text, 'mentions' => [participantEntry($member, $text, 'Zzyzx')]])
        ->assertSessionHasNoErrors();
    runSendJob($this->conversation->telegram_chat_id);
    // Refusée : le membre n'est pas de ce groupe.
    storeReply($this->conversation, ['content' => $text, 'mentions' => [[...participantEntry($member, $text, 'Zzyzx'), 'participant_id' => 999999]]])
        ->assertSessionHasErrors('mentions');

    $traces = json_encode([
        array_map(fn ($log): array => [$log->message, $log->context], $logged->getArrayCopy()),
        ActivityLog::query()->get()->toArray(),
        serialize($broadcast->getArrayCopy()),
        serialize(Queue::pushedJobs()),
    ], JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR);

    expect($traces)->not->toContain('Zzyzx')->not->toContain('Texte-distinctif')->not->toContain('909808707');
})->with(['success' => 'sendMessage.ok', 'refusal' => 'sendMessage.bad_request']);
