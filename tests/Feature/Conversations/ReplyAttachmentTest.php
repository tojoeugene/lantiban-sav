<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Réponse avec un fichier joint (F07, R29, Q48) : validation avant tout
 * enregistrement, rangement sur le disque privé, pièce jointe `stored`.
 */

beforeEach(function () {
    Storage::fake('attachments');
});

function replyAsAgent(): array
{
    $data = conversationPerimeter();
    test()->actingAs($data['users']['agent']);

    return [$data['conversations']['S-open'], $data];
}

it('records a pending document reply with its stored attachment and pushes one job', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => 'Voici la facture', 'file' => uploadedFixture('facture.pdf')])
        ->assertRedirect(route('conversations.show', $conversation));

    $message = Message::query()->sole();
    $attachment = Attachment::query()->sole();
    expect($message->message_type)->toBe(MessageType::Document)
        ->and($message->content)->toBe('Voici la facture')
        ->and($message->send_status)->toBe(SendStatus::Pending)
        ->and($attachment->message_id)->toBe($message->id)
        ->and($attachment->status)->toBe(AttachmentStatus::Stored)
        ->and($attachment->storage_path)->toMatch('#^\d{4}/\d{2}/[0-9a-f-]{36}$#')
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->original_name)->toBe('facture.pdf')
        ->and($attachment->telegram_file_id)->toBeNull()
        ->and($attachment->size)->toBe(filesize(base_path('tests/Fixtures/files/facture.pdf')));
    expect(Storage::disk('attachments')->get($attachment->storage_path))
        ->toBe(file_get_contents(base_path('tests/Fixtures/files/facture.pdf')));
    Queue::assertPushed(SendPendingMessages::class, 1);
    Queue::assertPushedOn('telegram-outbound', SendPendingMessages::class);
    Http::assertNothingSent();
});

it('accepts a file without text and stores no caption', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture('pixel.png')])->assertRedirect();

    $message = Message::query()->sole();
    expect($message->content)->toBeNull()->and($message->message_type)->toBe(MessageType::Photo);
});

it('still requires a text without a file', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => ''])->assertSessionHasErrors(['content' => 'Saisissez une réponse.']);

    expect(Message::query()->count())->toBe(0);
});

it('refuses a file over the limit before anything is stored', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => UploadedFile::fake()->create('big.pdf', 21 * 1024)])
        ->assertSessionHasErrors(['file' => 'Le fichier dépasse 20 Mo.']);

    expect(Message::query()->count())->toBe(0)->and(Attachment::query()->count())->toBe(0)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
});

it('measures the limit against ATTACHMENT_MAX_SIZE_MB, exactly at the limit included', function () {
    Queue::fake();
    config(['sav.attachments.max_size_mb' => 1]);
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture('facture.pdf', padTo: 1_048_577)])
        ->assertSessionHasErrors(['file' => 'Le fichier dépasse 1 Mo.']);
    expect(Message::query()->count())->toBe(0)->and(Storage::disk('attachments')->allFiles())->toBe([]);

    storeReply($conversation, ['file' => uploadedFixture('facture.pdf', padTo: 1_048_576)])->assertSessionHasNoErrors();
    expect(Message::query()->count())->toBe(1);
});

it('refuses a type read from the content, whatever the name or the announced type', function (string $fixture, string $as) {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => 'x', 'file' => uploadedFixture($fixture, $as)])
        ->assertSessionHasErrors(['file' => "Ce type de fichier n'est pas accepté."]);

    expect(Message::query()->count())->toBe(0)->and(Attachment::query()->count())->toBe(0)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
})->with([
    'executable named pdf' => ['programme.exe', 'facture.pdf'],
    'html named jpg' => ['page.html', 'photo.jpg'],
    'svg' => ['dessin.svg', 'dessin.svg'],
    'empty file' => ['vide.bin', 'vide.pdf'],
    'plain zip named docx' => ['archive.zip', 'devis.docx'],
]);

it('accepts the allowed types and records the sniffed type, not the client one', function (string $fixture, string $as, string $mime) {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => 'x', 'file' => uploadedFixture($fixture, $as)])->assertSessionHasNoErrors();

    expect(Attachment::query()->sole()->mime_type)->toBe($mime);
})->with([
    'pdf' => ['facture.pdf', 'facture.pdf', 'application/pdf'],
    'png' => ['pixel.png', 'pixel.png', 'image/png'],
    'jpeg' => ['photo.jpg', 'photo.jpg', 'image/jpeg'],
    'docx' => ['devis.docx', 'devis.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'txt' => ['notes.txt', 'notes.txt', 'text/plain'],
    'png under another name' => ['pixel.png', 'document.bin', 'image/png'],
]);

it('refuses two files', function (array $payload) {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => 'x', ...$payload])
        ->assertSessionHasErrors(['file' => 'Joignez un seul fichier.']);

    expect(Message::query()->count())->toBe(0)->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
})->with([
    'array in file' => [fn () => ['file' => [uploadedFixture('facture.pdf'), uploadedFixture('pixel.png')]]],
    'file and other' => [fn () => ['file' => uploadedFixture('facture.pdf'), 'other' => uploadedFixture('pixel.png')]],
]);

it('limits the caption to 1 024 characters when a file is attached, and the text to 4 096 otherwise', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => str_repeat('a', 1025), 'file' => uploadedFixture('facture.pdf')])
        ->assertSessionHasErrors(['content' => 'La légende ne doit pas dépasser 1 024 caractères.']);
    expect(Message::query()->count())->toBe(0);

    storeReply($conversation, ['content' => str_repeat('a', 1024), 'file' => uploadedFixture('facture.pdf')])->assertSessionHasNoErrors();
    storeReply($conversation, ['content' => str_repeat('a', 4096)])->assertSessionHasNoErrors();
    expect(Message::query()->count())->toBe(2);
});

it('sends a photo-sized image as a photo and the rest as documents', function (string $fixture, int $padTo, MessageType $type) {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture($fixture, padTo: $padTo)])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->message_type)->toBe($type);
})->with([
    'jpeg of 3 Mo' => ['photo.jpg', 3 * 1_048_576, MessageType::Photo],
    'png of 12 Mo' => ['pixel.png', 12 * 1_048_576, MessageType::Document],
    'gif' => ['anim.gif', 0, MessageType::Document],
    'docx' => ['devis.docx', 0, MessageType::Document],
]);

it('sends an image with extreme proportions as a document', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();
    $path = tempFile(pngOfSize(1, 30));

    storeReply($conversation, ['file' => new UploadedFile($path, 'fine.png', 'image/png', null, true)])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->message_type)->toBe(MessageType::Document);
});

it('follows the R17 matrix with a file: nothing is inspected or stored without the right', function (string $who, int $status) {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$who]);

    storeReply($data['conversations']['S-open'], ['file' => uploadedFixture('facture.pdf')])->assertStatus($status);

    if ($status === 302) {
        expect(Message::query()->count())->toBe(1)->and(Storage::disk('attachments')->allFiles())->toHaveCount(1);
    } else {
        expect(Message::query()->count())->toBe(0)->and(Attachment::query()->count())->toBe(0)
            ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    }
})->with('reply roles');

it('answers 404 outside the perimeter without storing the file', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    storeReply($data['conversations']['L-free'], ['file' => uploadedFixture('facture.pdf')])->assertNotFound();

    expect(Message::query()->count())->toBe(0)->and(Storage::disk('attachments')->allFiles())->toBe([]);
});

it('rolls back the message and the attachment and deletes the written file when the history fails', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeReply($conversation, ['file' => uploadedFixture('facture.pdf')])->assertStatus(500);

    expect(Message::query()->count())->toBe(0)->and(Attachment::query()->count())->toBe(0)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
});

it('fails the reply as unreachable when the queue is down and keeps the file for a retry', function () {
    $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('redis down'));
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture('facture.pdf')])->assertRedirect();

    $message = Message::query()->sole();
    expect($message->send_status)->toBe(SendStatus::Failed)
        ->and($message->send_failure)->toBe(SendFailure::Unreachable)
        ->and(Storage::disk('attachments')->allFiles())->toHaveCount(1);

    // Ici « Réessayer » reste proposé : le fichier est toujours sur le disque.
    expect(inertiaGet(route('conversations.show', $conversation))->json('props.thread.messages.0.retryable'))->toBeTrue();
});

it('records the same history line as a text reply, without any file data', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['content' => 'Légende secrète', 'file' => uploadedFixture('facture.pdf', 'nom-secret.pdf')])->assertRedirect();

    $log = ActivityLog::query()->sole();
    expect(json_encode($log->details))->not->toContain('nom-secret')->not->toContain('Légende secrète')->not->toContain('pdf');
});

it('shows the sent file in the thread like a received one and lets those who read download it', function () {
    Queue::fake();
    [$conversation, $data] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture('facture.pdf')])->assertRedirect();
    storeReply($conversation, ['file' => uploadedFixture('pixel.png')])->assertRedirect();

    $thread = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages');
    $pdf = Attachment::query()->where('mime_type', 'application/pdf')->sole();
    expect($thread[0]['type'])->toBe('document')
        ->and($thread[0]['attachments'])->toBe([[
            'id' => $pdf->id, 'status' => 'stored', 'name' => 'facture.pdf', 'mimeType' => 'application/pdf',
            'size' => $pdf->size, 'previewable' => false, 'notice' => null,
        ]])
        ->and($thread[1]['type'])->toBe('photo')
        ->and($thread[1]['attachments'][0]['previewable'])->toBeTrue();

    $this->get(route('attachments.download', $pdf))->assertOk();
    expect(Storage::disk('attachments')->get($pdf->storage_path))->toBe(file_get_contents(base_path('tests/Fixtures/files/facture.pdf')));

    $this->actingAs($data['users']['intervenant']);
    $this->get(route('attachments.download', $pdf))->assertNotFound();
});

it('hands the attachment rules to the thread page only', function () {
    [$conversation] = replyAsAgent();

    inertiaGet(route('conversations.show', $conversation))->assertOk()
        ->assertJsonPath('props.attachmentRules.maxSizeMb', 20)
        ->assertJsonPath('props.attachmentRules.accept', fn (string $accept): bool => str_contains($accept, '.pdf') && str_contains($accept, '.docx'));

    expect(inertiaGet(route('conversations.index'))->assertOk()->json('props'))->not->toHaveKey('attachmentRules');
});

it('hides a sent file from an agent of another team', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();
    storeReply($conversation, ['file' => uploadedFixture('facture.pdf')])->assertRedirect();
    $pdf = Attachment::query()->sole();

    $this->actingAs(User::factory()->withRole(RoleName::Agent)->create());

    $this->get(route('attachments.download', $pdf))->assertNotFound();
});

it('stores the file under a name whose extension matches its content', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();

    storeReply($conversation, ['file' => uploadedFixture('notes.txt', 'facture.vbs')])->assertRedirect();

    expect(Attachment::query()->sole()->original_name)->toBe('facture.txt');
});

it('reports a database failure without the bindings, and deletes the written file', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn ($event) => $logs->append($event));
    $pdo = new PDOException('SQLSTATE[23505]: Unique violation: duplicate key value');
    (new ReflectionProperty(PDOException::class, 'code'))->setValue($pdo, '23505');
    $query = new QueryException('pgsql', 'insert into "attachments" ("original_name") values (?)', ['nom-secret.pdf', 'Légende secrète'], $pdo);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow($query);

    storeReply($conversation, ['content' => 'Légende secrète', 'file' => uploadedFixture('facture.pdf', 'nom-secret.pdf')])->assertStatus(500);

    $text = '';
    foreach ($logs as $log) {
        $text .= $log->message."\n".json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
        foreach ($log->context as $value) {
            if ($value instanceof Throwable) {
                $text .= (string) $value."\n";
            }
        }
    }
    expect($text)->toContain('ReplyNotStored')->not->toContain('nom-secret')->not->toContain('Légende secrète')
        ->and(Message::query()->count())->toBe(0)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
});

it('rethrows the original error when the written file cannot be deleted either', function () {
    Queue::fake();
    [$conversation] = replyAsAgent();
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new LogicException('history down'));
    $disk = Mockery::mock(Storage::disk('attachments'))->makePartial();
    $disk->shouldReceive('delete')->andThrow(new RuntimeException('disk gone'));
    Storage::set('attachments', $disk);
    $thrown = null;

    try {
        $this->withoutExceptionHandling();
        storeReply($conversation, ['file' => uploadedFixture('facture.pdf')]);
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(LogicException::class)->and($thrown?->getMessage())->toBe('history down')
        ->and(Message::query()->count())->toBe(0);
});
