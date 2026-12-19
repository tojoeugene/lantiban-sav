<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Actions\RetryReply;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use Database\Factories\AttachmentFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Envoi d'une réponse avec fichier (F07, R10, Q48) : `sendPhoto` ou
 * `sendDocument` en multipart, fichier relu sur le disque privé. Telegram est
 * simulé par les fixtures `sendPhoto.*` et `sendDocument.*`.
 */

beforeEach(function () {
    Storage::fake('attachments');
});

function pendingFileReply(Conversation $conversation, string $fixture = 'facture.pdf', ?string $caption = 'Voici la facture', ?MessageType $type = null, ?Message $replyTo = null): Message
{
    $author = User::factory()->admin()->create();
    $bytes = (string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}"));
    $path = '2026/12/'.Str::uuid();
    Storage::disk('attachments')->put($path, $bytes);

    $message = Message::factory()->for($conversation)->outgoing($author)->pending()->create([
        'message_type' => $type ?? ($fixture === 'pixel.png' ? MessageType::Photo : MessageType::Document),
        'content' => $caption,
        'reply_to_message_id' => $replyTo?->id,
    ]);

    AttachmentFactory::new()->stored($path)->create([
        'message_id' => $message->id,
        'telegram_file_id' => null,
        'original_name' => $fixture,
        'mime_type' => (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),
        'size' => strlen($bytes),
    ]);

    return $message;
}

function fileCalls(string $method = 'sendDocument'): int
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), "/{$method}"))->count();
}

it('sends one multipart sendDocument with the caption, the bytes and the file name, then stores the file id', function () {
    $uploads = captureUploads();
    fakeTelegram(['sendDocument' => 'sendDocument.ok']);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot7100000001:TEST-outbound-secret-token/sendDocument' && $request->isMultipart());
    expect($uploads)->toHaveCount(1)
        ->and($uploads[0]['fields'])->toBe(['chat_id' => '5550001', 'caption' => 'Voici la facture', 'disable_content_type_detection' => 'true'])
        ->and(str_contains($uploads[0]['body'], (string) file_get_contents(base_path('tests/Fixtures/files/facture.pdf'))))->toBeTrue()
        ->and($uploads[0]['body'])->toContain('filename="facture.pdf"');
    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Sent)
        ->and($reply->telegram_message_id)->toBe(558)
        ->and($reply->telegram_date?->toIso8601ZuluString())->toBe('2026-12-18T13:21:00Z')
        ->and(Attachment::query()->sole()->telegram_file_id)->toBe('OUT-DOC-1')
        ->and($reply->send_attempted_at)->not->toBeNull();
});

it('sends a photo without caption when there is no text, and keeps the largest size as file id', function () {
    $uploads = captureUploads();
    fakeTelegram(['sendPhoto' => 'sendPhoto.ok']);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation, 'pixel.png', null);

    runSendJob($conversation->telegram_chat_id);

    Http::assertSentCount(1);
    expect($uploads[0]['method'])->toBe('sendPhoto')
        ->and($uploads[0]['fields'])->toBe(['chat_id' => '5550001'])
        ->and($uploads[0]['body'])->toContain('filename="pixel.png"');
    expect($reply->fresh()->telegram_message_id)->toBe(557)
        ->and(Attachment::query()->sole()->telegram_file_id)->toBe('OUT-PHOTO-L');
});

it('adds the topic and the quote as flat multipart fields', function () {
    $uploads = captureUploads();
    fakeTelegram(['sendDocument' => 'sendDocument.ok']);
    $conversation = outboundConversation(forum: true);
    $quoted = Message::factory()->for($conversation)->create(['telegram_message_id' => 42]);
    pendingFileReply($conversation, replyTo: $quoted);

    runSendJob($conversation->telegram_chat_id);

    expect($uploads[0]['fields']['chat_id'])->toBe('-1001234')
        ->and($uploads[0]['fields']['message_thread_id'])->toBe('12')
        ->and(json_decode($uploads[0]['fields']['reply_parameters'], true))->toBe(['message_id' => 42, 'allow_sending_without_reply' => true]);
});

it('sends a text reply then a file reply of one chat in order', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok', 'sendDocument' => 'sendDocument.ok']);
    $conversation = outboundConversation();
    $author = User::factory()->admin()->create();
    Message::factory()->for($conversation)->outgoing($author)->pending()->create(['content' => 'Texte d\'abord']);
    pendingFileReply($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);
    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertSentInOrder([
        fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'),
        fn (Request $request): bool => str_ends_with($request->url(), '/sendDocument'),
    ]);
});

it('retries a 5xx four times with the file kept on disk, then resends the same bytes on retry', function () {
    $this->freezeTime();
    Queue::fake();
    $uploads = captureUploads();
    fakeTelegram(['sendDocument' => 'sendMessage.server_error']);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);
    $chatId = $conversation->telegram_chat_id;

    foreach ([5, 30, 120, 0] as $delay) {
        runSendJob($chatId);
        $this->travel($delay)->seconds();
    }

    expect($reply->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($reply->fresh()->send_failure)->toBe(SendFailure::Unreachable)
        ->and(fileCalls())->toBe(4)
        ->and(Storage::disk('attachments')->allFiles())->toHaveCount(1);

    app(RetryReply::class)->handle(User::factory()->admin()->create(), $reply);
    runSendJob($chatId);

    expect($uploads)->toHaveCount(5)
        ->and(str_contains($uploads[4]['body'], (string) file_get_contents(base_path('tests/Fixtures/files/facture.pdf'))))->toBeTrue();
});

it('marks the reply uncertain after one call when Telegram gave no answer to the upload', function () {
    Http::fake(['api.telegram.org/*' => Http::failedConnection('cURL error 28: Operation timed out after 60000 milliseconds with 0 bytes received')]);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    expect($reply->fresh()->send_failure)->toBe(SendFailure::Uncertain)
        ->and(fileCalls())->toBe(1);

    runSendJob($conversation->telegram_chat_id)->assertNotReleased();
    expect(fileCalls())->toBe(1);
});

it('never resends a file reply whose attempt date is already set', function () {
    Http::fake();
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);
    $reply->forceFill(['send_attempted_at' => now()->subMinute()])->save();

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertNothingSent();
    expect($reply->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($reply->fresh()->send_failure)->toBe(SendFailure::Uncertain);
});

it('fails a refused file with the Telegram reason, keeps the file and resends it on retry', function () {
    Queue::fake();
    fakeTelegram(['sendDocument' => ['sendDocument.bad_request', 'sendDocument.ok']]);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);

    runSendJob($conversation->telegram_chat_id);

    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::Refused)
        ->and($reply->send_failure->notice($reply->error_message))->toBe("Telegram a refusé l'envoi : Bad Request: file must be non-empty")
        ->and(Storage::disk('attachments')->allFiles())->toHaveCount(1);

    app(RetryReply::class)->handle(User::factory()->admin()->create(), $reply);
    runSendJob($conversation->telegram_chat_id);

    expect($reply->fresh()->send_status)->toBe(SendStatus::Sent)->and(fileCalls())->toBe(2);
});

it('fails the reply as file_missing without any call or attempt date when the file left the disk', function () {
    Http::fake();
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);
    Storage::disk('attachments')->delete(Attachment::query()->sole()->storage_path);

    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    Http::assertNothingSent();
    $reply->refresh();
    expect($reply->send_status)->toBe(SendStatus::Failed)
        ->and($reply->send_failure)->toBe(SendFailure::FileMissing)
        ->and($reply->send_attempted_at)->toBeNull();

    expect(SendFailure::FileMissing->notice(null))->toBe('Le fichier joint est introuvable. Joignez-le à une nouvelle réponse.');
});

it('shows the file_missing notice under the reply in the thread', function () {
    Http::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $author = $data['users']['agent'];
    $message = Message::factory()->for($conversation)->outgoing($author)->pending()->create(['message_type' => MessageType::Document]);
    AttachmentFactory::new()->stored('2026/12/'.Str::uuid())->create(['message_id' => $message->id]);

    runSendJob($conversation->telegram_chat_id);

    $this->actingAs($author);
    $props = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages.0');
    expect($props['sendStatus'])->toBe('failed')
        ->and($props['sendError'])->toBe('Le fichier joint est introuvable. Joignez-le à une nouvelle réponse.')
        ->and($props['retryable'])->toBeFalse();
});

it('fails the reply as file_missing when the attachment row has no path', function () {
    Http::fake();
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);
    Attachment::query()->update(['storage_path' => null]);

    runSendJob($conversation->telegram_chat_id);

    Http::assertNothingSent();
    expect($reply->fresh()->send_failure)->toBe(SendFailure::FileMissing);
});

it('marks the reply uncertain when the connection is reset during the upload', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 56: Recv failure: Connection reset by peer for https://api.telegram.org/bot7100000001:TEST-outbound-secret-token/sendDocument'));
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation);

    runSendJob($conversation->telegram_chat_id);

    expect($reply->fresh()->send_failure)->toBe(SendFailure::Uncertain);
});

it('releases the job on a 429 and sends the same bytes again on the next attempt', function (string $method, string $fixture, string $ok) {
    $this->freezeTime();
    $uploads = captureUploads();
    fakeTelegram([$method => ['sendMessage.too_many_requests', $ok]]);
    $conversation = outboundConversation();
    $reply = pendingFileReply($conversation, $fixture);

    runSendJob($conversation->telegram_chat_id)->assertReleased(7);

    // Rien n'a été accepté : toujours en attente, sans date de tentative, fichier gardé.
    expect($reply->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($reply->fresh()->send_attempted_at)->toBeNull()
        ->and(Storage::disk('attachments')->allFiles())->toHaveCount(1)
        ->and($uploads)->toHaveCount(1);

    $this->travel(7)->seconds();
    runSendJob($conversation->telegram_chat_id)->assertReleased(0);

    $bytes = (string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}"));
    expect($uploads)->toHaveCount(2)
        ->and($uploads[0]['method'])->toBe($method)
        ->and(str_contains($uploads[0]['body'], $bytes))->toBeTrue()
        ->and(str_contains($uploads[1]['body'], $bytes))->toBeTrue()
        ->and($reply->fresh()->send_status)->toBe(SendStatus::Sent);
})->with([
    'document' => ['sendDocument', 'facture.pdf', 'sendDocument.ok'],
    'photo' => ['sendPhoto', 'pixel.png', 'sendPhoto.ok'],
]);
