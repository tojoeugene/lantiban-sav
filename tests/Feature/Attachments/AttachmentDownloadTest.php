<?php

use App\Domain\Messages\Models\Attachment;
use Database\Factories\AttachmentFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('attachments');
});

it('serves a stored file to an agent as a download', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], 'facture.pdf');

    $response = $this->get(route('attachments.download', $attachment))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=facture.pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->streamedContent())->toBe(file_get_contents(base_path('tests/Fixtures/files/facture.pdf')));
});

it('serves an image inline on the preview route and every other file as a download', function (string $fixture, ?string $mime, bool $inline) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], $fixture, $mime === null ? [] : ['mime_type' => $mime, 'original_name' => 'photo.jpg']);

    $response = $this->get(route('attachments.preview', $attachment))->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->headers->get('Content-Type'))->toBe($inline ? 'image/png' : 'application/octet-stream')
        ->and($response->headers->get('Content-Disposition'))->toStartWith($inline ? 'inline' : 'attachment')
        ->and($response->streamedContent())->toBe(file_get_contents(base_path("tests/Fixtures/files/{$fixture}")));
})->with([
    'png' => ['pixel.png', null, true],
    'pdf' => ['facture.pdf', null, false],
    'html' => ['page.html', 'text/html', false],
    'svg' => ['dessin.svg', 'image/svg+xml', false],
]);

it('cleans the name of the downloaded file', function (?string $original, ?string $mime, string $expected) {
    $attachment = AttachmentFactory::new()->make(['id' => 77, 'original_name' => $original, 'mime_type' => $mime]);

    expect($attachment->downloadName())->toBe($expected);
})->with([
    'path traversal' => ['../../etc/passwd', null, 'passwd'],
    'windows path' => ['C:\\Users\\x\\facture.pdf', null, 'facture.pdf'],
    'quotes and line breaks' => ["\"devis\"\r\n.pdf", null, 'devis.pdf'],
    'bidi override' => ["\u{202E}fdp.exe", null, 'fdp.exe'],
    'accents' => ['reçu été.pdf', null, 'reçu été.pdf'],
    'no name' => [null, 'image/png', 'fichier-77.png'],
    'dots only' => ['...', 'application/pdf', 'fichier-77.pdf'],
]);

it('sends the accented name in the encoded filename parameter', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], 'facture.pdf', ['original_name' => 'reçu été.pdf']);

    $disposition = $this->get(route('attachments.download', $attachment))->assertOk()->headers->get('Content-Disposition');

    expect($disposition)->toContain("filename*=utf-8''re%C3%A7u%20%C3%A9t%C3%A9.pdf");
});

it('gives access by permission and perimeter on both routes', function (string $route, string $role, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$role]);
    $attachment = storedAttachment($data['conversations']['S-open'], 'facture.pdf');

    $this->get(route($route, $attachment))->assertStatus($status);
})->with(['attachments.download', 'attachments.preview'])->with('attachment roles');

it('keeps files out of reach of a conversation outside the perimeter', function (string $conversation, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations'][$conversation], 'facture.pdf');

    $this->get(route('attachments.download', $attachment))->assertStatus($status);
    $this->get(route('attachments.preview', $attachment))->assertStatus($status);
})->with([
    'free in another team' => ['L-free', 404],
    'assigned to the agent' => ['L-assigned', 200],
    'without team' => ['N-none', 404],
]);

it('answers 404 to an unknown id and a login redirect to a guest', function () {
    $data = conversationPerimeter();
    $attachment = storedAttachment($data['conversations']['S-open'], 'facture.pdf');

    $this->get(route('attachments.download', $attachment))->assertRedirect(route('login'));
    $this->get(route('attachments.preview', $attachment))->assertRedirect(route('login'));

    $this->actingAs($data['users']['agent']);
    $this->get('/pieces-jointes/999999')->assertNotFound();
    $this->get('/pieces-jointes/999999/apercu')->assertNotFound();
    $this->get('/pieces-jointes/abc')->assertNotFound();
});

it('answers 404 when the attachment is not stored', function (string $state) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $message = storedAttachment($data['conversations']['S-open'], 'facture.pdf')->message_id;
    $attachment = AttachmentFactory::new()->{$state}()->create(['message_id' => $message, 'storage_path' => '2026/12/'.Str::uuid()]);
    Storage::disk('attachments')->put((string) $attachment->storage_path, 'x');

    $this->get(route('attachments.download', $attachment))->assertNotFound();
    $this->get(route('attachments.preview', $attachment))->assertNotFound();
})->with(['pending', 'tooLarge', 'failed']);

it('answers 404 and logs only the id when the stored file is missing from the disk', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], 'facture.pdf');
    Storage::disk('attachments')->delete((string) $attachment->storage_path);
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $logs->append($event));

    $this->get(route('attachments.download', $attachment))->assertNotFound();

    $missing = collect($logs)->first(fn (MessageLogged $log): bool => $log->message === 'Attachment file missing');
    expect($missing)->not->toBeNull()
        ->and($missing->context)->toBe(['attachment_id' => $attachment->id])
        ->and(Attachment::query()->count())->toBe(1);
});

it('serves a previewable image as a download, not inline, on the download route', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], 'pixel.png');

    $response = $this->get(route('attachments.download', $attachment))->assertOk();

    expect($attachment->isPreviewable())->toBeTrue()
        ->and($response->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('downloads text, empty and unknown files as attachments and never previews them', function (string $fixture) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], $fixture);

    foreach (['attachments.download', 'attachments.preview'] as $route) {
        $response = $this->get(route($route, $attachment))->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('application/octet-stream')
            ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
            ->and($response->streamedContent())->toBe((string) file_get_contents(base_path("tests/Fixtures/files/{$fixture}")));
    }

    expect($attachment->isPreviewable())->toBeFalse();
})->with(['notes.txt', 'vide.bin', 'inconnu.bin']);

it('answers 200 with a valid header whatever the characters of the name', function (string $route, string $fixture, string $name) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $attachment = storedAttachment($data['conversations']['S-open'], $fixture, ['original_name' => $name]);

    $response = $this->get(route($route, $attachment))->assertOk();
    $disposition = (string) $response->headers->get('Content-Disposition');

    expect($disposition)->toMatch('/^(attachment|inline); filename=/')
        ->and($disposition)->toContain("filename*=utf-8''")
        ->and(preg_match('/filename="?([^";]*)/', $disposition, $match))->toBe(1)
        ->and($match[1])->not->toContain('/')->not->toContain('\\');
})->with([
    'download vulgar fraction' => ['attachments.download', 'facture.pdf', 'devis ½ journée.pdf'],
    'download division sign' => ['attachments.download', 'facture.pdf', 'a÷b.pdf'],
    'download fullwidth slash' => ['attachments.download', 'facture.pdf', 'a／b.pdf'],
    'preview vulgar fraction' => ['attachments.preview', 'pixel.png', 'photo ½.png'],
    'preview fullwidth slash' => ['attachments.preview', 'pixel.png', 'a／b.png'],
    'preview fraction slash' => ['attachments.preview', 'pixel.png', "a\u{2044}b.png"],
]);

it('keeps the extension when a long name is shortened', function () {
    $attachment = AttachmentFactory::new()->make(['id' => 5, 'original_name' => str_repeat('é', 200).'.pdf']);

    expect(mb_strlen($attachment->downloadName()))->toBe(150)
        ->and($attachment->downloadName())->toEndWith('é.pdf');
});
