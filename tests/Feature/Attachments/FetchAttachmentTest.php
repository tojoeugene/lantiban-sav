<?php

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Events\AttachmentFailed;
use App\Domain\Messages\Events\AttachmentStored;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Exceptions\AttachmentFetchFailed;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Database\Factories\AttachmentFactory;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

const FA_SECRET = 'fetch-attachment-secret-0123456789';
const FA_TOKEN = '7100000002:TEST-file-secret-token';

/**
 * Pièce jointe `pending` d'un message entrant d'un bot au token connu.
 *
 * @param  array<string, mixed>  $attributes
 */
function pendingAttachment(array $attributes = []): Attachment
{
    $conversation = outboundConversation(bot: TelegramBot::factory()->create(['token_encrypted' => FA_TOKEN]));
    $message = Message::factory()->for($conversation)->create();

    return AttachmentFactory::new()->pending()->create([
        'message_id' => $message->id,
        'telegram_file_id' => 'PHOTO-FILE-L',
        'original_name' => null,
        'mime_type' => null,
        'size' => null,
        ...$attributes,
    ]);
}

/**
 * @return list<string>
 */
function requestedUrls(): array
{
    return Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->values()->all();
}

beforeEach(function () {
    Storage::fake('attachments');
});

it('fetches a received photo end to end after the reception commits', function () {
    Event::fake([AttachmentStored::class]);
    fakeTelegram(['getFile' => 'getFile.pixel']);
    fakeTelegramFile(['pixel.png']);
    $bot = TelegramBot::factory()->create(['webhook_secret' => FA_SECRET, 'token_encrypted' => FA_TOKEN]);

    receiveTelegramUpdate($bot, 'private_photo_caption', secret: FA_SECRET);

    $attachment = Attachment::query()->sole();
    $disk = Storage::disk('attachments');
    expect($attachment->status)->toBe(AttachmentStatus::Stored)
        ->and($attachment->storage_path)->toMatch('#^\d{4}/\d{2}/[0-9a-f-]{36}$#')
        ->and($disk->get($attachment->storage_path))->toBe(file_get_contents(base_path('tests/Fixtures/files/pixel.png')))
        ->and($attachment->mime_type)->toBe('image/png')
        ->and($attachment->size)->toBe(70)
        ->and($attachment->error_message)->toBeNull();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.FA_TOKEN.'/getFile'
        && $request['file_id'] === 'PHOTO-FILE-L');
    expect(requestedUrls())->toContain('https://api.telegram.org/file/bot'.FA_TOKEN.'/photos/file_1.jpg');

    $message = $attachment->message;
    Event::assertDispatched(AttachmentStored::class, fn (AttachmentStored $event): bool => $event->attachmentId === $attachment->id
        && $event->messageId === $message->id
        && $event->conversationId === $message->conversation_id);
});

it('queues the fetch on the default queue after reception and calls nothing', function () {
    Queue::fake([FetchTelegramAttachment::class]);
    $bot = TelegramBot::factory()->create(['webhook_secret' => FA_SECRET]);

    receiveTelegramUpdate($bot, 'private_photo_caption', secret: FA_SECRET);

    $attachment = Attachment::query()->sole();
    Queue::assertPushed(FetchTelegramAttachment::class, 1);
    Queue::assertPushedOn('default', FetchTelegramAttachment::class, fn (FetchTelegramAttachment $job): bool => $job->attachmentId === $attachment->id);
    expect($attachment->status)->toBe(AttachmentStatus::Pending);
    Http::assertNothingSent();
});

it('fetches nothing when the reception transaction rolls back', function () {
    fakeTelegram(['getFile' => 'getFile.pixel']);
    $attachment = pendingAttachment();

    try {
        DB::transaction(function () use ($attachment): void {
            FetchTelegramAttachment::dispatch($attachment->id);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    Http::assertNothingSent();
    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Pending);
});

it('does nothing for an attachment that is no longer pending', function (string $state) {
    $attachment = pendingAttachment();
    Attachment::query()->whereKey($attachment->id)->delete();
    $row = AttachmentFactory::new()->{$state}('2026/12/existing')->create(['message_id' => $attachment->message_id]);
    $before = $row->fresh()->getAttributes();

    runFetchJob($row->id);

    Http::assertNothingSent();
    expect($row->fresh()->getAttributes())->toBe($before);
})->with([
    'stored' => ['stored'],
    'failed' => ['failed'],
    'too large' => ['tooLarge'],
]);

it('deletes its file and sends no event when another fetch claimed the row first', function () {
    Event::fake([AttachmentStored::class]);
    $attachment = pendingAttachment();
    fakeTelegram(['getFile' => 'getFile.pixel']);
    Http::fake(function (Request $request) use ($attachment) {
        if (! str_starts_with($request->url(), 'https://api.telegram.org/file/')) {
            return null;
        }

        // Une autre récupération a fini pendant le téléchargement.
        Attachment::query()->whereKey($attachment->id)->update(['status' => AttachmentStatus::Stored]);

        return Http::response((string) file_get_contents(base_path('tests/Fixtures/files/pixel.png')));
    });

    runFetchJob($attachment->id);

    expect(Storage::disk('attachments')->allFiles())->toBe([]);
    Event::assertNotDispatched(AttachmentStored::class);
});

it('marks a file announced as too big without calling Telegram', function () {
    Event::fake([AttachmentFailed::class]);
    $bot = TelegramBot::factory()->create(['webhook_secret' => FA_SECRET]);

    receiveTelegramUpdate($bot, 'private_document_pdf', function (array $update): array {
        $update['message']['document']['file_size'] = 26_214_400;

        return $update;
    }, FA_SECRET);

    $attachment = Attachment::query()->sole();
    expect($attachment->status)->toBe(AttachmentStatus::TooLarge)
        ->and($attachment->error_message)->toBeNull()
        ->and($attachment->storage_path)->toBeNull()
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Http::assertNothingSent();
    Event::assertDispatched(AttachmentFailed::class, fn (AttachmentFailed $event): bool => $event->attachmentId === $attachment->id);
});

it('marks a file as too big when getFile reveals or refuses its size', function (string $fixture) {
    fakeTelegram(['getFile' => $fixture]);
    $attachment = pendingAttachment();

    runFetchJob($attachment->id);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::TooLarge)
        ->and(Storage::disk('attachments')->allFiles())->toBe([])
        ->and(requestedUrls())->toHaveCount(1);
})->with([
    'announced by getFile' => ['getFile.large'],
    'refused by Telegram' => ['getFile.too_big'],
]);

it('stops reading and marks the file too big when the download exceeds the limit', function () {
    config(['sav.attachments.max_size_mb' => 1]);
    fakeTelegram(['getFile' => 'getFile.no_size']);
    Http::fake(['https://api.telegram.org/file/*' => Http::response(str_repeat('a', 1_048_577))]);
    $attachment = pendingAttachment();

    runFetchJob($attachment->id);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::TooLarge)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
});

it('follows the size setting', function () {
    config(['sav.attachments.max_size_mb' => 1]);
    $attachment = pendingAttachment(['size' => 2_097_152]);

    runFetchJob($attachment->id);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::TooLarge);
    Http::assertNothingSent();
});

it('fails the attempt when the downloaded size differs from the announced one', function (int $delta) {
    fakeTelegram(['getFile' => 'getFile.pixel']);
    $bytes = (string) file_get_contents(base_path('tests/Fixtures/files/pixel.png'));
    Http::fake(['https://api.telegram.org/file/*' => Http::response($delta > 0 ? $bytes.str_repeat('x', $delta) : substr($bytes, 0, $delta))]);
    $attachment = pendingAttachment();

    expect(fn () => runFetchJob($attachment->id))->toThrow(AttachmentFetchFailed::class, 'size mismatch');

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Pending)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
})->with([
    'more bytes' => [10],
    'fewer bytes' => [-10],
]);

it('waits for a Telegram rate limit without counting an attempt', function (string $variant, int $seconds) {
    $variant === 'with retry_after'
        ? fakeTelegram(['getFile' => 'getFile.too_many_requests'])
        : Http::fake(['https://api.telegram.org/bot*/getFile' => Http::response(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests'], 429)]);
    $attachment = pendingAttachment();

    runFetchJob($attachment->id)->assertReleased($seconds);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Pending);
})->with([
    'with retry_after' => ['with retry_after', 7],
    'without retry_after' => ['without retry_after', 5],
]);

it('fails after three exceptions with a safe error message', function (string $failing, string $expected, int $requests) {
    config(['queue.default' => 'database']);
    Event::fake([AttachmentFailed::class]);
    if ($failing === 'getFile') {
        fakeTelegram(['getFile' => 'getFile.server_error']);
    } else {
        fakeTelegram(['getFile' => 'getFile.pixel']);
        fakeTelegramFile([500]);
    }
    $attachment = pendingAttachment();

    FetchTelegramAttachment::dispatch($attachment->id);
    runWorkerThreeTimes('default');

    $fresh = $attachment->fresh();
    expect($fresh->status)->toBe(AttachmentStatus::Failed)
        ->and($fresh->error_message)->toBe($expected)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(Storage::disk('attachments')->allFiles())->toBe([])
        ->and(Http::recorded()->filter(fn (array $pair): bool => str_ends_with($pair[0]->url(), $failing === 'getFile' ? '/getFile' : '/photos/file_1.jpg'))->count())->toBe($requests);
    Event::assertDispatched(AttachmentFailed::class, fn (AttachmentFailed $event): bool => $event->attachmentId === $attachment->id);
})->with([
    'getFile fails' => ['getFile', 'Telegram getFile failed (500): Internal Server Error', 3],
    'download fails' => ['download', 'Telegram downloadFile failed (500): download failed', 3],
]);

it('marks a file without Telegram reference as failed', function () {
    $attachment = pendingAttachment(['telegram_file_id' => null]);

    runFetchJob($attachment->id);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Failed)
        ->and($attachment->fresh()->error_message)->toBe('no file reference');
    Http::assertNothingSent();
});

it('turns a transport error into a failure without the address', function () {
    fakeTelegram(['getFile' => 'getFile.pixel']);
    Http::fake(['https://api.telegram.org/file/*' => fn () => throw new ConnectionException('cURL error 28: https://api.telegram.org/file/bot'.FA_TOKEN.'/photos/file_1.jpg')]);
    $attachment = pendingAttachment();

    try {
        runFetchJob($attachment->id);
    } catch (AttachmentFetchFailed $e) {
        expect($e->getMessage())->toBe('Telegram downloadFile failed: connection failed')
            ->and($e->getPrevious())->toBeNull();

        return;
    }

    $this->fail('The job should have failed.');
});

it('reads the type from the content of the fetched file, whatever its Telegram path', function (string $fixture, string $mime, bool $previewable) {
    $bytes = (string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}"));
    Http::fake(['https://api.telegram.org/bot*/getFile' => Http::response(['ok' => true, 'result' => [
        'file_id' => 'PHOTO-FILE-L', 'file_size' => strlen($bytes), 'file_path' => 'photos/file_9.jpg',
    ]])]);
    fakeTelegramFile([$fixture]);
    $attachment = pendingAttachment();

    runFetchJob($attachment->id);

    $fresh = $attachment->fresh();
    expect($fresh->status)->toBe(AttachmentStatus::Stored)
        ->and($fresh->mime_type)->toBe($mime)
        ->and($fresh->size)->toBe(strlen($bytes))
        ->and($fresh->isPreviewable())->toBe($previewable)
        ->and(Storage::disk('attachments')->get((string) $fresh->storage_path))->toBe($bytes);
})->with([
    'png' => ['pixel.png', 'image/png', true],
    'svg' => ['dessin.svg', 'image/svg+xml', false],
    'html' => ['page.html', 'text/html', false],
    'plain text' => ['notes.txt', 'text/plain', false],
    'empty file' => ['vide.bin', 'application/octet-stream', false],
    'unknown binary' => ['inconnu.bin', 'application/octet-stream', false],
]);

it('deletes the written file when the claim fails after the write', function () {
    fakeTelegram(['getFile' => 'getFile.pixel']);
    fakeTelegramFile(['pixel.png']);
    $attachment = pendingAttachment();
    DB::listen(function ($query): void {
        if (str_starts_with($query->sql, 'update "attachments"')) {
            throw new RuntimeException('boom');
        }
    });

    expect(fn () => runFetchJob($attachment->id))->toThrow(AttachmentFetchFailed::class, 'RuntimeException');

    expect(Storage::disk('attachments')->allFiles())->toBe([])
        ->and(Attachment::query()->whereKey($attachment->id)->value('status'))->toBe(AttachmentStatus::Pending);
});

it('waits without counting an attempt when the file URL is rate limited', function () {
    fakeTelegram(['getFile' => 'getFile.pixel']);
    fakeTelegramFile([429]);
    $attachment = pendingAttachment();

    runFetchJob($attachment->id)->assertReleased(5);

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Pending);
});

it('is unique per attachment and keeps its failure safety nets', function () {
    $job = new FetchTelegramAttachment(42);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('42')
        ->and($job->uniqueFor)->toBe(600)
        ->and($job->failOnTimeout)->toBeTrue()
        ->and($job->timeout)->toBeLessThan(90);
});

it('does not fail or skip MessageReceived when the queue is down after the commit', function () {
    Event::fake([MessageReceived::class]);
    $real = app(Dispatcher::class);
    $bus = Mockery::mock($real)->makePartial();
    $bus->shouldReceive('dispatch')
        ->with(Mockery::on(fn ($job): bool => $job instanceof FetchTelegramAttachment))
        ->andThrow(new RuntimeException('redis down'));
    $bus->shouldReceive('dispatch')->andReturnUsing(fn ($job) => $real->dispatch($job));
    app()->instance(Dispatcher::class, $bus);
    $bot = TelegramBot::factory()->create(['webhook_secret' => FA_SECRET]);

    receiveTelegramUpdate($bot, 'private_photo_caption', secret: FA_SECRET);

    $attachment = Attachment::query()->sole();
    expect($attachment->status)->toBe(AttachmentStatus::Pending)
        ->and(Message::query()->count())->toBe(1);
    Event::assertDispatched(MessageReceived::class);
});
