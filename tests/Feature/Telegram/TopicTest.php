<?php

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\TelegramMessage;
use Illuminate\Database\UniqueConstraintViolationException;

function topicConversation(int $threadId): Conversation
{
    return Conversation::query()->where('telegram_message_thread_id', $threadId)->sole();
}

it('gives each topic of a forum its own conversation, and the general topic the thread-less one', function () {
    $bot = telegramBotWithSecret();

    foreach (['forum_text_livraisons', 'forum_text_factures', 'forum_text_general'] as $fixture) {
        receiveTelegramUpdate($bot, $fixture);
    }

    $chat = TelegramChat::query()->sole();
    expect($chat->is_forum)->toBeTrue()
        ->and(Conversation::query()->where('telegram_chat_id', $chat->id)->count())->toBe(3)
        ->and(Conversation::query()->pluck('telegram_message_thread_id')->sort()->values()->all())->toBe([null, 11, 12])
        ->and(Message::query()->count())->toBe(3);

    foreach ([11, 12] as $threadId) {
        $conversation = topicConversation($threadId);
        expect($conversation->messages()->count())->toBe(1)
            ->and($conversation->unread_count)->toBe(1);
    }
    expect(Conversation::query()->whereNull('telegram_message_thread_id')->sole()->messages()->sole()->content)
        ->toBe('Question hors sujet.');
});

it('refuses a second conversation for the same topic or for the thread-less group in the database', function (?int $thread) {
    $bot = telegramBotWithSecret();
    foreach (['forum_text_livraisons', 'forum_text_general'] as $fixture) {
        receiveTelegramUpdate($bot, $fixture);
    }

    Conversation::query()->forceCreate([
        'telegram_chat_id' => TelegramChat::query()->sole()->id,
        'telegram_message_thread_id' => $thread,
    ]);
})->with([11, null])->throws(UniqueConstraintViolationException::class);

it('accepts the conversation of another topic of the same chat in the database', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'forum_text_livraisons');

    Conversation::query()->forceCreate([
        'telegram_chat_id' => TelegramChat::query()->sole()->id,
        'telegram_message_thread_id' => 12,
    ]);

    expect(Conversation::query()->count())->toBe(2);
});

it('creates the conversation of a topic at its creation and renames it later', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_topic_created_livraisons');

    $conversation = topicConversation(11);
    expect($conversation->topic_name)->toBe('Livraisons')
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->last_message_at)->toBeNull()
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->team_id)->toBe($bot->default_team_id)
        ->and(Message::query()->count())->toBe(0);

    receiveTelegramUpdate($bot, 'forum_topic_edited_livraisons');

    $conversation = topicConversation(11);
    expect($conversation->topic_name)->toBe('Livraisons Tana')
        ->and($conversation->unread_count)->toBe(0)
        ->and(Message::query()->count())->toBe(0);

    // Le message cité garde le nom d'origine : il ne remplace pas un nom connu.
    receiveTelegramUpdate($bot, 'forum_text_livraisons');

    $conversation = topicConversation(11);
    expect($conversation->topic_name)->toBe('Livraisons Tana')
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->unread_count)->toBe(1);
    expect(Conversation::query()->count())->toBe(1);
});

it('takes the topic name from the quoted creation message only while it is unknown', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_text_factures');

    expect(topicConversation(12)->topic_name)->toBe('Factures');

    receiveTelegramUpdate($bot, 'forum_text_factures', function (array $update): array {
        $update['update_id'] = 900000998;
        $update['message']['message_id'] = 99;
        $update['message']['reply_to_message']['forum_topic_created']['name'] = 'Autre nom';

        return $update;
    });

    expect(topicConversation(12)->topic_name)->toBe('Factures')
        ->and(topicConversation(12)->messages()->count())->toBe(2);
});

it('ignores a quoted message that is not the creation message of the topic', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_text_factures', function (array $update): array {
        $update['message']['reply_to_message']['message_id'] = 7;

        return $update;
    });

    expect(topicConversation(12)->topic_name)->toBeNull();
});

it('keeps the name and the conversation state when a rename carries no name', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'forum_text_livraisons');
    $name = topicConversation(11)->topic_name;
    topicConversation(11)->forceFill(['status' => ConversationStatus::Closed])->save();

    receiveTelegramUpdate($bot, 'forum_topic_edited_livraisons', function (array $update): array {
        $update['message']['forum_topic_edited'] = (object) [];

        return $update;
    });

    expect(topicConversation(11)->topic_name)->toBe($name)
        ->and(topicConversation(11)->status)->toBe(ConversationStatus::Closed);
});

it('renames a closed topic without reopening it or touching its unread count', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'forum_text_livraisons');
    topicConversation(11)->forceFill(['status' => ConversationStatus::Closed])->save();
    $lastMessageAt = topicConversation(11)->last_message_at;

    receiveTelegramUpdate($bot, 'forum_topic_edited_livraisons');

    $conversation = topicConversation(11);
    expect($conversation->topic_name)->toBe('Livraisons Tana')
        ->and($conversation->status)->toBe(ConversationStatus::Closed)
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->last_message_at?->equalTo($lastMessageAt))->toBeTrue();
});

it('records no topic name for a blank name', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_topic_edited_livraisons', function (array $update): array {
        $update['message']['forum_topic_edited']['name'] = '   ';

        return $update;
    });

    expect(Conversation::query()->count())->toBe(0);
});

it('does not record the rename of the general topic', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_topic_edited_livraisons', function (array $update): array {
        unset($update['message']['message_thread_id'], $update['message']['is_topic_message']);

        return $update;
    });

    expect(Conversation::query()->count())->toBe(0);
});

it('puts a message in a topic only for a forum supergroup with is_topic_message', function (string $why, Closure $tweak) {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'forum_text_livraisons', $tweak);

    $conversation = Conversation::query()->sole();
    expect($conversation->telegram_message_thread_id)->toBeNull($why)
        ->and($conversation->topic_name)->toBeNull($why)
        ->and($conversation->messages()->count())->toBe(1);
})->with([
    'chat is not a forum' => ['chat is not a forum', function (array $update): array {
        $update['message']['chat']['is_forum'] = false;

        return $update;
    }],
    'message is not a topic message' => ['message is not a topic message', function (array $update): array {
        unset($update['message']['is_topic_message']);

        return $update;
    }],
    'chat is a basic group' => ['chat is a basic group', function (array $update): array {
        $update['message']['chat']['type'] = 'group';

        return $update;
    }],
]);

it('reads topic data from a message in TelegramMessage', function () {
    $message = telegramUpdate('forum_text_livraisons')['message'];

    expect(TelegramMessage::topicThreadId($message))->toBe(11)
        ->and(TelegramMessage::quotedTopicName($message))->toBe('Livraisons')
        ->and(TelegramMessage::isService($message))->toBeFalse()
        ->and(TelegramMessage::isService(['forum_topic_closed' => []]))->toBeTrue()
        ->and(TelegramMessage::topicThreadId(telegramUpdate('forum_text_general')['message']))->toBeNull();
});
