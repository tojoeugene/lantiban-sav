<?php

use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Database\Factories\AttachmentFactory;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const ALS_TOKEN = '7100000002:TEST-file-secret-token';

/**
 * Tout ce qui a été journalisé : message, contexte et exceptions en texte.
 *
 * @param  ArrayObject<int, MessageLogged>  $logs
 */
function attachmentLoggedText(ArrayObject $logs): string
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

beforeEach(function () {
    Storage::fake('attachments');
});

it('leaks no token, address, file reference or byte in logs, errors or failed jobs', function (string $scenario) {
    config(['queue.default' => 'database']);
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));

    match ($scenario) {
        'getFile 500' => fakeTelegram(['getFile' => 'getFile.server_error']),
        'download 500' => [fakeTelegram(['getFile' => 'getFile.pixel']), fakeTelegramFile([500])],
        'guzzle error' => [
            fakeTelegram(['getFile' => 'getFile.pixel']),
            Http::fake(['https://api.telegram.org/file/*' => fn () => throw new RequestException('Error creating resource: [url] https://api.telegram.org/file/bot'.ALS_TOKEN.'/photos/file_1.jpg', new Request('GET', 'https://api.telegram.org/file/bot'.ALS_TOKEN.'/photos/file_1.jpg'))]),
        ],
        'connection error' => [
            fakeTelegram(['getFile' => 'getFile.pixel']),
            Http::fake(['https://api.telegram.org/file/*' => fn () => throw new ConnectionException('cURL error 7: Failed to connect to https://api.telegram.org/file/bot'.ALS_TOKEN.'/photos/file_1.jpg')]),
        ],
    };

    $conversation = outboundConversation(bot: TelegramBot::factory()->create(['token_encrypted' => ALS_TOKEN]));
    $attachment = AttachmentFactory::new()->pending()->create([
        'message_id' => Message::factory()->for($conversation)->create()->id,
        'telegram_file_id' => 'PHOTO-FILE-L',
        'original_name' => null,
    ]);

    FetchTelegramAttachment::dispatch($attachment->id);
    runWorkerThreeTimes('default');

    expect($attachment->fresh()->status)->toBe(AttachmentStatus::Failed);

    $failed = DB::table('failed_jobs')->get();
    $everything = attachmentLoggedText($logs)."\n".$attachment->fresh()->error_message."\n"
        .$failed->map(fn (object $row): string => $row->payload."\n".$row->exception)->implode("\n");

    expect($failed)->toHaveCount(1)
        ->and($everything)
        ->not->toContain(ALS_TOKEN)
        ->not->toContain('TEST-file-secret-token')
        ->not->toContain('api.telegram.org')
        ->not->toContain('/file/bot')
        ->not->toContain('PHOTO-FILE-L')
        ->not->toContain('photos/file_1')
        ->not->toContain('IHDR')
        ->and(attachmentLoggedText($logs))->toContain('"attachment_id":'.$attachment->id);
})->with(['getFile 500', 'download 500', 'guzzle error', 'connection error']);

it('keeps the Telegram reference, storage path and error out of the model JSON', function () {
    $attachment = Attachment::factory()->failed()->make(['telegram_file_id' => 'SECRET-FILE', 'storage_path' => '2026/12/secret']);

    expect(json_encode($attachment->toArray()))
        ->not->toContain('SECRET-FILE')
        ->not->toContain('2026/12/secret')
        ->not->toContain('error_message');
});
