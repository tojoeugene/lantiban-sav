<?php

use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\AttachmentFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('attachments');
});

it('presents each attachment with its state, preview flag and notice, and no internal reference', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $conversation = $data['conversations']['S-open'];

    $png = storedAttachment($conversation, 'pixel.png');
    $pdf = storedAttachment($conversation, 'facture.pdf');
    $html = storedAttachment($conversation, 'page.html', ['original_name' => 'photo.jpg']);
    $message = $png->message_id;
    $pending = AttachmentFactory::new()->pending()->create(['message_id' => $message, 'telegram_file_id' => 'SECRET-FILE-ID-123456']);
    $tooLarge = AttachmentFactory::new()->tooLarge()->create(['message_id' => $message]);
    $failed = AttachmentFactory::new()->failed()->create(['message_id' => $message]);

    $response = inertiaGet(route('conversations.show', $conversation))->assertOk();
    $attachments = collect($response->json('props.thread.messages'))->pluck('attachments')->flatten(1)->keyBy('id');
    $body = $response->getContent();

    expect($attachments)->toHaveCount(6)
        ->and($attachments[$png->id])->toBe(['id' => $png->id, 'status' => 'stored', 'name' => 'pixel.png', 'mimeType' => 'image/png', 'size' => 70, 'previewable' => true, 'notice' => null])
        ->and($attachments[$pdf->id]['previewable'])->toBeFalse()
        ->and($attachments[$pdf->id]['notice'])->toBeNull()
        ->and($attachments[$html->id]['mimeType'])->toBe('text/html')
        ->and($attachments[$html->id]['previewable'])->toBeFalse()
        ->and($attachments[$pending->id]['notice'])->toBe('Récupération du fichier…')
        ->and($attachments[$tooLarge->id]['notice'])->toBe('Fichier trop volumineux pour être récupéré (limite 20 Mo).')
        ->and($attachments[$failed->id]['notice'])->toBe("Le fichier n'a pas pu être récupéré.")
        ->and($attachments->pluck('previewable')->filter()->count())->toBe(1)
        ->and($body)->not->toContain('SECRET-FILE-ID-123456')
        ->not->toContain('telegram_file_id')
        ->not->toContain('storage_path')
        ->not->toContain('error_message')
        ->not->toContain('Internal Server Error');
});

it('shows the size limit from the setting', function () {
    config(['sav.attachments.max_size_mb' => 5]);
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $conversation = $data['conversations']['S-open'];
    $message = Message::factory()->for($conversation)->ofType(MessageType::Document, null)->create();
    AttachmentFactory::new()->tooLarge()->create(['message_id' => $message->id]);

    $notice = inertiaGet(route('conversations.show', $conversation))->json('props.thread.messages.0.attachments.0.notice');

    expect($notice)->toBe('Fichier trop volumineux pour être récupéré (limite 5 Mo).');
});

it('does not block the thread, a reply or a note when a file is pending or failed', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $conversation = $data['conversations']['S-open'];
    $message = Message::factory()->for($conversation)->ofType(MessageType::Document, 'Voici le devis')->create();
    AttachmentFactory::new()->failed()->create(['message_id' => $message->id]);
    AttachmentFactory::new()->pending()->create(['message_id' => $message->id]);

    $attachments = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.thread.messages.0.attachments');
    storeReply($conversation, ['content' => 'Bien reçu'])->assertRedirect();
    storeNote($conversation, ['content' => 'À suivre'])->assertRedirect();

    expect($attachments)->toHaveCount(2)
        ->and($conversation->messages()->where('content', 'Bien reçu')->exists())->toBeTrue()
        ->and($conversation->messages()->where('content', 'À suivre')->exists())->toBeTrue();
    Queue::assertPushed(SendPendingMessages::class);
});
