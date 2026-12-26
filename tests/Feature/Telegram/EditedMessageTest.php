<?php

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Actions\RecordIncomingMessage;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const ED_SECRET = 'edited-message-secret-0123456789';

function editedSend(string $fixture, ?Closure $tweak = null): void
{
    receiveTelegramUpdate(test()->editBot, $fixture, $tweak, ED_SECRET);
}

beforeEach(function () {
    Queue::fake([FetchTelegramAttachment::class]);
    $this->editBot = telegramBotWithSecret(ED_SECRET);
});

function editedStatus(int $updateId): UpdateStatus
{
    return TelegramUpdate::query()->where('update_id', $updateId)->sole()->status;
}

function editedUtc(?CarbonImmutable $date): ?string
{
    return $date?->utc()->toIso8601ZuluString();
}

it('replaces only the content and the edit date of a known private message', function () {
    editedSend('private_text');

    editedSend('edited_message');

    $message = Message::query()->sole();
    expect($message->telegram_message_id)->toBe(101)
        ->and($message->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.")
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and(editedUtc($message->telegram_date))->toBe('2025-12-18T06:40:00Z')
        ->and($message->message_type)->toBe(MessageType::Text)
        ->and($message->direction)->toBe(MessageDirection::Incoming)
        ->and($message->raw_payload)->toEqual(telegramUpdate('private_text')['message'])
        ->and($message->raw_payload['text'])->toBe("Bonjour, ma commande n'est pas arrivée.")
        ->and(editedStatus(900000001))->toBe(UpdateStatus::Processed)
        ->and(editedStatus(900000013))->toBe(UpdateStatus::Processed);
});

it('leaves the conversation and the event untouched when a message is edited', function () {
    editedSend('private_text');
    $conversation = Conversation::query()->sole();
    $conversation->forceFill(['status' => ConversationStatus::Closed, 'unread_count' => 0])->save();
    $lastMessageAt = editedUtc($conversation->fresh()?->last_message_at);
    Event::fake([MessageReceived::class]);

    editedSend('edited_message');

    $after = Conversation::query()->sole();
    expect($after->status)->toBe(ConversationStatus::Closed)
        ->and($after->unread_count)->toBe(0)
        ->and(editedUtc($after->last_message_at))->toBe($lastMessageAt)
        ->and($lastMessageAt)->toBe('2025-12-18T06:40:00Z')
        ->and(Message::query()->sole()->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.");
    Event::assertNotDispatched(MessageReceived::class);
});

it('edits a topic message without touching the other topic', function () {
    editedSend('forum_text_livraisons');
    editedSend('forum_text_factures');
    $before = Message::query()->where('telegram_message_id', 15)->sole()->toArray();
    $conversationsBefore = Conversation::query()->orderBy('id')->get()->toArray();

    editedSend('forum_text_livraisons_edited');

    $edited = Message::query()->where('telegram_message_id', 14)->sole();
    $other = Message::query()->where('telegram_message_id', 15)->sole();
    expect(Message::query()->count())->toBe(2)
        ->and(Conversation::query()->count())->toBe(2)
        ->and($edited->conversation->telegram_message_thread_id)->toBe(11)
        ->and($edited->content)->toBe('Le colis est parti ce matin, livraison demain.')
        ->and(editedUtc($edited->edited_at))->toBe('2025-12-18T07:27:00Z')
        ->and($other->toArray())->toBe($before)
        ->and(Conversation::query()->orderBy('id')->get()->toArray())->toBe($conversationsBefore)
        ->and($other->content)->toBe('Où trouver la facture de novembre ?')
        ->and($other->edited_at)->toBeNull();
});

it('applies a repeated edit once', function () {
    editedSend('private_text');

    editedSend('edited_message');
    editedSend('edited_message');

    expect(TelegramUpdate::query()->where('update_id', 900000013)->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1)
        ->and(editedUtc(Message::query()->sole()->edited_at))->toBe('2025-12-18T06:51:00Z');
});

it('ignores an edit older than the recorded one', function () {
    editedSend('private_text');
    editedSend('edited_message');

    editedSend('edited_message', function (array $update): array {
        $update['update_id'] = 900000209;
        $update['edited_message']['edit_date'] = 1766040600;
        $update['edited_message']['text'] = 'Ancien texte';

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.")
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and(editedStatus(900000209))->toBe(UpdateStatus::Processed);
});

it('applies a newer edit over an older one', function () {
    editedSend('private_text');
    editedSend('edited_message');

    editedSend('edited_message', function (array $update): array {
        $update['update_id'] = 900000210;
        $update['edited_message']['edit_date'] = 1766040720;
        $update['edited_message']['text'] = 'Texte plus récent';

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->content)->toBe('Texte plus récent')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:52:00Z');
});

it('replaces the caption of a file message and keeps its type and attachment', function () {
    editedSend('private_photo_caption');

    editedSend('private_photo_caption_edited');

    $message = Message::query()->sole();
    $attachment = $message->attachments()->sole();
    expect($message->content)->toBe("Routeur abîmé à l'arrivée")
        ->and($message->message_type)->toBe(MessageType::Photo)
        ->and($message->raw_payload['caption'])->toBe('Routeur abîmé')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T07:26:00Z')
        ->and($attachment->telegram_file_id)->toBe('PHOTO-FILE-L')
        ->and(Message::query()->count())->toBe(1);
});

it('empties the content when the caption is removed by an edit', function () {
    editedSend('private_photo_caption');

    editedSend('private_photo_caption_edited', function (array $update): array {
        unset($update['edited_message']['caption']);

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->content)->toBeNull()
        ->and($message->message_type)->toBe(MessageType::Photo)
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T07:26:00Z')
        ->and($message->attachments()->count())->toBe(1);
});

it('keeps type and attachment when an edit replaces the media', function () {
    editedSend('private_photo_caption');

    editedSend('private_photo_caption_edited', function (array $update): array {
        unset($update['edited_message']['photo']);
        $update['edited_message']['document'] = ['file_id' => 'OTHER-FILE', 'file_unique_id' => 'U'];

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->message_type)->toBe(MessageType::Photo)
        ->and($message->attachments()->count())->toBe(1)
        ->and($message->attachments()->sole()->telegram_file_id)->toBe('PHOTO-FILE-L');
});

it('does nothing for an edited service message and marks the update processed', function () {
    editedSend('private_text');
    $before = Message::query()->sole()->toArray();
    $chatBefore = TelegramChat::query()->sole()->toArray();
    $participantBefore = TelegramParticipant::query()->sole()->toArray();
    $conversationBefore = Conversation::query()->sole()->toArray();

    editedSend('edited_message', function (array $update): array {
        unset($update['edited_message']['text']);
        $update['edited_message']['pinned_message'] = ['message_id' => 1];
        $update['edited_message']['from']['first_name'] = 'Renommé';
        $update['edited_message']['chat']['first_name'] = 'Renommé';

        return $update;
    });

    expect(editedStatus(900000013))->toBe(UpdateStatus::Processed)
        ->and(Message::query()->count())->toBe(1)
        ->and(Message::query()->sole()->toArray())->toBe($before)
        ->and(TelegramChat::query()->sole()->toArray())->toBe($chatBefore)
        ->and(TelegramParticipant::query()->sole()->toArray())->toBe($participantBefore)
        ->and(Conversation::query()->sole()->toArray())->toBe($conversationBefore);
});

it('creates nothing for an edited service message alone', function () {
    editedSend('edited_message', function (array $update): array {
        unset($update['edited_message']['text']);
        $update['edited_message']['pinned_message'] = ['message_id' => 1];

        return $update;
    });

    expect(editedStatus(900000013))->toBe(UpdateStatus::Processed)
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChatMember::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('applies an edit with the same edit date as the stored one', function () {
    editedSend('private_text');
    editedSend('edited_message');

    editedSend('edited_message', function (array $update): array {
        $update['update_id'] = 900000211;
        $update['edited_message']['text'] = 'Même date, autre texte';

        return $update;
    });

    $message = Message::query()->sole();
    expect(TelegramUpdate::query()->where('update_id', 900000211)->sole()->status)->toBe(UpdateStatus::Processed)
        ->and($message->content)->toBe('Même date, autre texte')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and(Message::query()->count())->toBe(1);
});

it('records an edit with an unknown original in a forum topic with its author as member', function () {
    editedSend('forum_text_livraisons_edited');

    $conversation = Conversation::query()->sole();
    $message = Message::query()->sole();
    $author = TelegramParticipant::query()->where('telegram_user_id', 5000000001)->sole();
    expect($conversation->telegram_message_thread_id)->toBe(11)
        ->and($conversation->unread_count)->toBe(1)
        ->and($message->conversation_id)->toBe($conversation->id)
        ->and($message->content)->toBe('Le colis est parti ce matin, livraison demain.')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T07:27:00Z')
        ->and(editedUtc($message->telegram_date))->toBe('2025-12-18T07:04:40Z')
        ->and(TelegramChatMember::query()->where('telegram_participant_id', $author->id)->count())->toBe(1);
});

it('applies a newer edit when the insert of an unknown original loses a race', function () {
    $real = app(RecordIncomingMessage::class);
    $mock = Mockery::mock(RecordIncomingMessage::class);
    $mock->shouldReceive('handle')->once()->andReturnUsing(
        function ($bot, $chat, $sender, array $message, $raw, $threadId, $editedAt) use ($real) {
            // Un autre traitement a déjà enregistré ce message avec une modification plus ancienne.
            $older = $message;
            $older['text'] = 'Ancien texte';
            $real->handle($bot, $chat, $sender, $older, $raw, $threadId, CarbonImmutable::createFromTimestampUTC(1766040600));

            return null;
        },
    );
    app()->instance(RecordIncomingMessage::class, $mock);

    editedSend('edited_message');

    $message = Message::query()->sole();
    expect($message->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.")
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('ignores an edited message of a channel without any chat', function () {
    editedSend('edited_message', function (array $update): array {
        $update['edited_message']['chat'] = ['id' => -1001000000099, 'title' => 'Canal', 'type' => 'channel'];

        return $update;
    });

    expect(editedStatus(900000013))->toBe(UpdateStatus::Ignored)
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('records an edit whose original is unknown as a new incoming message with both dates', function () {
    Event::fake([MessageReceived::class]);

    editedSend('edited_message');

    $message = Message::query()->sole();
    $conversation = Conversation::query()->sole();
    expect($message->direction)->toBe(MessageDirection::Incoming)
        ->and($message->message_type)->toBe(MessageType::Text)
        ->and($message->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.")
        ->and(editedUtc($message->telegram_date))->toBe('2025-12-18T06:40:00Z')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and($message->raw_payload)->toEqual(telegramUpdate('edited_message')['edited_message'])
        ->and($conversation->team_id)->toBe($this->editBot->default_team_id)
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and(editedUtc($conversation->last_message_at))->toBe('2025-12-18T06:40:00Z');
    Event::assertDispatchedTimes(MessageReceived::class, 1);
});

it('reopens a closed conversation when an edit has an unknown original', function () {
    editedSend('private_text_second');
    Conversation::query()->update(['status' => ConversationStatus::Closed, 'unread_count' => 0]);

    editedSend('edited_message');

    $conversation = Conversation::query()->sole();
    expect($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->unread_count)->toBe(1)
        ->and(Message::query()->count())->toBe(2);
});

it('keeps the edited content when the original arrives after its edit', function () {
    editedSend('edited_message');

    editedSend('private_text');

    $message = Message::query()->sole();
    expect($message->content)->toBe("Bonjour, ma commande n'est toujours pas arrivée.")
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T06:51:00Z')
        ->and(Conversation::query()->sole()->unread_count)->toBe(1)
        ->and(editedStatus(900000001))->toBe(UpdateStatus::Processed);
});

// Deux processus Telegram (E06-REQ-15) : la modification peut être traitée avant
// son original.
it('keeps one message with its edited text and one attachment, in both processing orders', function (array $fixtures) {
    foreach ($fixtures as $fixture) {
        editedSend($fixture);
    }

    $message = Message::query()->sole();
    expect($message->content)->toBe("Routeur abîmé à l'arrivée")
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T07:26:00Z')
        ->and($message->attachments()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
    Queue::assertPushed(FetchTelegramAttachment::class, 1);
})->with([
    'original first' => [['private_photo_caption', 'private_photo_caption_edited']],
    'edit first' => [['private_photo_caption_edited', 'private_photo_caption']],
]);

it('records an unknown edited file message with its attachment', function () {
    editedSend('private_photo_caption_edited');

    $message = Message::query()->sole();
    expect($message->message_type)->toBe(MessageType::Photo)
        ->and($message->content)->toBe("Routeur abîmé à l'arrivée")
        ->and(editedUtc($message->telegram_date))->toBe('2025-12-18T07:20:00Z')
        ->and(editedUtc($message->edited_at))->toBe('2025-12-18T07:26:00Z')
        ->and($message->attachments()->sole()->telegram_file_id)->toBe('PHOTO-FILE-L');
});

it('fails an edit without edit_date after 3 attempts with a sanitized error', function () {
    config(['queue.default' => 'database']);
    $update = telegramUpdate('edited_message');
    unset($update['edited_message']['edit_date']);
    postTelegramUpdate($this->editBot, $update, ED_SECRET)->assertOk();

    runWorkerThreeTimes();

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Failed)
        ->and($row->attempts)->toBe(3)
        ->and($row->error_message)->toBe('MalformedUpdate: edited_message.edit_date missing')
        ->and(Message::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0);
});

it('names the edited_message key in the other malformed edit errors', function (string $field, string $expected) {
    config(['queue.default' => 'database']);
    $update = telegramUpdate('edited_message');
    unset($update['edited_message'][$field]);
    postTelegramUpdate($this->editBot, $update, ED_SECRET)->assertOk();

    runWorkerThreeTimes();

    expect(TelegramUpdate::query()->sole()->error_message)->toBe($expected)
        ->and(Message::query()->count())->toBe(0);
})->with([
    ['chat', 'MalformedUpdate: edited_message.chat missing'],
    ['message_id', 'MalformedUpdate: edited_message.message_id missing'],
    ['date', 'MalformedUpdate: edited_message.date missing'],
    ['from', 'MalformedUpdate: edited_message.from missing'],
]);

it('rolls back an edit when the conversation of an unknown original cannot be created', function () {
    config(['queue.default' => 'database']);
    Conversation::created(fn () => throw new RuntimeException('boom'));
    postTelegramUpdate($this->editBot, telegramUpdate('edited_message'), ED_SECRET)->assertOk();

    runWorkerThreeTimes();

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Failed)
        ->and($row->error_message)->toBe('RuntimeException')
        ->and(Message::query()->count())->toBe(0);
});

it('never calls Telegram while editing messages', function () {
    Http::fake();

    editedSend('private_text');
    editedSend('edited_message');
    editedSend('private_photo_caption');
    editedSend('private_photo_caption_edited');

    Http::assertNothingSent();
});

it('queues the fetch of a file carried by an edit whose original is unknown', function () {
    editedSend('private_photo_caption_edited');

    $attachment = Message::query()->sole()->attachments()->sole();
    Queue::assertPushed(FetchTelegramAttachment::class, 1);
    Queue::assertPushedOn('default', FetchTelegramAttachment::class, fn (FetchTelegramAttachment $job): bool => $job->attachmentId === $attachment->id);
});
