<?php

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Illuminate\Support\Facades\Queue;

const MT_SECRET = 'message-type-secret-0123456789';

beforeEach(function () {
    Queue::fake([FetchTelegramAttachment::class]);
    $this->typeBot = telegramBotWithSecret(MT_SECRET);
});

function typeSend(string $fixture, ?Closure $tweak = null): void
{
    receiveTelegramUpdate(test()->typeBot, $fixture, $tweak, MT_SECRET);
}

it('stores a location and a contact with their type, no content, no attachment and one unread each', function () {
    typeSend('private_location');
    typeSend('private_contact');

    $location = Message::query()->where('telegram_message_id', 122)->sole();
    $contact = Message::query()->where('telegram_message_id', 123)->sole();
    expect($location->message_type)->toBe(MessageType::Location)
        ->and($location->content)->toBeNull()
        ->and($contact->message_type)->toBe(MessageType::Contact)
        ->and($contact->content)->toBeNull()
        ->and(Attachment::query()->count())->toBe(0)
        ->and(Conversation::query()->sole()->unread_count)->toBe(2);
});

it('types the other messages without file', function (string $key, array $value, MessageType $type) {
    typeSend('private_text', function (array $update) use ($key, $value): array {
        unset($update['message']['text']);
        $update['message'][$key] = $value;
        if ($key === 'venue') {
            $update['message']['location'] = ['latitude' => 1.5, 'longitude' => 2.5];
        }

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->message_type)->toBe($type)
        ->and($message->content)->toBeNull()
        ->and(Attachment::query()->count())->toBe(0)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
})->with([
    'venue wins over its location' => ['venue', ['title' => 'Dépôt', 'address' => 'Tana'], MessageType::Venue],
    'poll' => ['poll', ['id' => 'p', 'question' => 'Q'], MessageType::Poll],
    'dice' => ['dice', ['emoji' => '🎲', 'value' => 3], MessageType::Dice],
    'game' => ['game', ['title' => 'x'], MessageType::Unsupported],
]);

it('types a message without any known content as unsupported', function () {
    typeSend('private_text', function (array $update): array {
        unset($update['message']['text']);

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->message_type)->toBe(MessageType::Unsupported)
        ->and($message->content)->toBeNull();
});

it('keeps text as the content of a text message even with a caption', function () {
    typeSend('private_text', function (array $update): array {
        $update['message']['caption'] = 'Légende ignorée';

        return $update;
    });

    $message = Message::query()->sole();
    expect($message->message_type)->toBe(MessageType::Text)
        ->and($message->content)->toBe("Bonjour, ma commande n'est pas arrivée.");
});

it('reopens a closed conversation on a location', function () {
    typeSend('private_text');
    Conversation::query()->update(['status' => ConversationStatus::Closed, 'unread_count' => 0]);

    typeSend('private_location');

    $conversation = Conversation::query()->sole();
    expect($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->unread_count)->toBe(1);
});

it('lets the animation win over the document Telegram attaches to it', function () {
    typeSend('private_animation');

    expect(Message::query()->sole()->message_type)->toBe(MessageType::Animation);
});
