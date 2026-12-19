<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramChat;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const AT_SECRET = 'attachment-secret-0123456789';

function attachmentSend(string $fixture, ?Closure $tweak = null): void
{
    receiveTelegramUpdate(test()->attBot, $fixture, $tweak, AT_SECRET);
}

beforeEach(function () {
    Queue::fake([FetchTelegramAttachment::class]);
    $this->attBot = telegramBotWithSecret(AT_SECRET);
});

it('stores a photo with its caption and one pending attachment of the largest size', function () {
    attachmentSend('private_photo_caption');

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->message_type)->toBe(MessageType::Photo)
        ->and($message->content)->toBe('Routeur abîmé')
        ->and($attachment->status)->toBe(AttachmentStatus::Pending)
        ->and($attachment->telegram_file_id)->toBe('PHOTO-FILE-L')
        ->and($attachment->size)->toBe(98112)
        ->and($attachment->original_name)->toBeNull()
        ->and($attachment->mime_type)->toBeNull()
        ->and($attachment->storage_path)->toBeNull()
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('keeps the largest photo size whatever the order of the sizes', function () {
    attachmentSend('private_photo_caption', function (array $update): array {
        $update['message']['photo'] = array_reverse($update['message']['photo']);

        return $update;
    });

    expect(Attachment::query()->sole()->telegram_file_id)->toBe('PHOTO-FILE-L')
        ->and(Attachment::query()->sole()->size)->toBe(98112);
});

it('keeps the later size when two photo sizes have the same area', function () {
    attachmentSend('private_photo_caption', function (array $update): array {
        $update['message']['photo'] = [
            ['file_id' => 'FIRST', 'file_unique_id' => 'U1', 'width' => 100, 'height' => 100],
            ['file_id' => 'SECOND', 'file_unique_id' => 'U2', 'width' => 100, 'height' => 100],
        ];

        return $update;
    });

    expect(Attachment::query()->sole()->telegram_file_id)->toBe('SECOND');
});

it('prefers a smaller photo size with a file id over a larger one without', function () {
    attachmentSend('private_photo_caption', function (array $update): array {
        unset($update['message']['photo'][2]['file_id']);

        return $update;
    });

    $attachment = Attachment::query()->sole();
    expect(Attachment::query()->count())->toBe(1)
        ->and($attachment->telegram_file_id)->toBe('PHOTO-FILE-M')
        ->and($attachment->size)->toBe(18240);
});

it('stores a pdf without caption with its name, mime type and size', function () {
    attachmentSend('private_document_pdf');

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->message_type)->toBe(MessageType::Document)
        ->and($message->content)->toBeNull()
        ->and($attachment->status)->toBe(AttachmentStatus::Pending)
        ->and($attachment->telegram_file_id)->toBe('DOC-FILE-ID')
        ->and($attachment->original_name)->toBe('facture-2025-118.pdf')
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->size)->toBe(48213)
        ->and($attachment->storage_path)->toBeNull();
});

it('stores a voice message with its mime type and size', function () {
    attachmentSend('private_voice');

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->message_type)->toBe(MessageType::Voice)
        ->and($attachment->telegram_file_id)->toBe('VOICE-FILE-ID')
        ->and($attachment->mime_type)->toBe('audio/ogg')
        ->and($attachment->size)->toBe(9120)
        ->and($attachment->original_name)->toBeNull();
});

it('stores an animation once, not as a document as well', function () {
    attachmentSend('private_animation');

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->message_type)->toBe(MessageType::Animation)
        ->and(Attachment::query()->count())->toBe(1)
        ->and($attachment->telegram_file_id)->toBe('ANIM-FILE-ID')
        ->and($attachment->original_name)->toBe('merci.mp4')
        ->and($attachment->mime_type)->toBe('video/mp4')
        ->and($attachment->size)->toBe(120400);
});

it('stores one pending attachment for each other kind of file', function (string $key) {
    attachmentSend('private_text', function (array $update) use ($key): array {
        unset($update['message']['text']);
        $update['message'][$key] = ['file_id' => 'F-ID', 'file_unique_id' => 'U'];

        return $update;
    });

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->message_type->value)->toBe($key)
        ->and($message->content)->toBeNull()
        ->and($attachment->telegram_file_id)->toBe('F-ID')
        ->and($attachment->status)->toBe(AttachmentStatus::Pending)
        ->and($attachment->original_name)->toBeNull()
        ->and($attachment->mime_type)->toBeNull()
        ->and($attachment->size)->toBeNull();
})->with(['video', 'audio', 'video_note', 'sticker']);

it('stores a sticker fixture with its file id', function () {
    attachmentSend('private_sticker');

    expect(Message::query()->sole()->message_type)->toBe(MessageType::Sticker)
        ->and(Attachment::query()->sole()->telegram_file_id)->toBe('STICKER-FILE-ID');
});

it('stores a group photo in the group conversation', function () {
    attachmentSend('group_text_revendeurs', function (array $update): array {
        unset($update['message']['text']);
        $update['message']['photo'] = [['file_id' => 'G-PHOTO', 'file_unique_id' => 'U', 'width' => 10, 'height' => 10]];
        $update['message']['caption'] = 'Photo du lot';

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->message_type)->toBe(MessageType::Photo)
        ->and($message->content)->toBe('Photo du lot')
        ->and($message->conversation->chat->telegram_chat_id)->toBe(-1001000000002)
        ->and($message->attachments()->sole()->telegram_file_id)->toBe('G-PHOTO')
        ->and(TelegramChat::query()->count())->toBe(1);
});

it('creates no attachment when the file has no file_id', function () {
    attachmentSend('private_document_pdf', function (array $update): array {
        unset($update['message']['document']['file_id']);

        return $update;
    });

    expect(Message::query()->sole()->message_type)->toBe(MessageType::Document)
        ->and(Attachment::query()->count())->toBe(0);
});

it('keeps only string and integer values of the file description', function () {
    attachmentSend('private_document_pdf', function (array $update): array {
        $update['message']['document']['file_name'] = ['x'];
        $update['message']['document']['mime_type'] = 12;
        $update['message']['document']['file_size'] = '48213';

        return $update;
    });

    $attachment = Attachment::query()->sole();
    expect($attachment->original_name)->toBeNull()
        ->and($attachment->mime_type)->toBeNull()
        ->and($attachment->size)->toBeNull()
        ->and($attachment->telegram_file_id)->toBe('DOC-FILE-ID');
});

it('creates one message and one attachment when the same photo is posted twice', function () {
    attachmentSend('private_photo_caption');
    attachmentSend('private_photo_caption');

    expect(Message::query()->count())->toBe(1)
        ->and(Attachment::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('never calls Telegram when receiving files', function () {
    Http::fake();

    foreach (['private_photo_caption', 'private_document_pdf', 'private_voice', 'private_animation', 'private_photo_caption_edited'] as $fixture) {
        attachmentSend($fixture);
    }

    Http::assertNothingSent();
    expect(Attachment::query()->where('status', '!=', AttachmentStatus::Pending->value)->count())->toBe(0)
        ->and(Attachment::query()->whereNotNull('storage_path')->count())->toBe(0);
});

it('hides the Telegram file id and the storage path when serialised', function () {
    attachmentSend('private_document_pdf');
    $attachment = Attachment::query()->sole();
    $attachment->forceFill(['storage_path' => 'attachments/secret.pdf'])->save();
    $fresh = Attachment::query()->sole();

    $array = $fresh->toArray();
    $json = $fresh->toJson();

    expect($array)->not->toHaveKeys(['telegram_file_id', 'storage_path'])
        ->and($json)->not->toContain('DOC-FILE-ID')
        ->and($json)->not->toContain('attachments/secret.pdf')
        ->and($array['original_name'])->toBe('facture-2025-118.pdf')
        ->and($array['status'])->toBe('pending');
});

it('stores the attachment row with the pending default and its message key', function () {
    attachmentSend('private_document_pdf');

    $row = DB::table('attachments')->first();
    expect($row->status)->toBe('pending')
        ->and($row->message_id)->toBe(Message::query()->sole()->id);
});
