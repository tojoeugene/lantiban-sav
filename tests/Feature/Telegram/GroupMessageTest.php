<?php

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Domain\Telegram\TelegramMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

function groupChat(int $telegramChatId): TelegramChat
{
    return TelegramChat::query()->where('telegram_chat_id', $telegramChatId)->sole();
}

function utc(int $timestamp): CarbonImmutable
{
    return CarbonImmutable::createFromTimestampUTC($timestamp);
}

it('records a group text in the conversation of its chat, with its author', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    $chat = groupChat(-1001000000002);
    $andry = TelegramParticipant::query()->where('telegram_user_id', 5000000001)->sole();
    $conversation = Conversation::query()->sole();
    $message = Message::query()->sole();

    expect($chat->type)->toBe(ChatType::Supergroup)
        ->and($chat->title)->toBe('Revendeurs Tana')
        ->and($chat->telegram_bot_id)->toBe($bot->id)
        ->and($conversation->telegram_chat_id)->toBe($chat->id)
        ->and($conversation->telegram_message_thread_id)->toBeNull()
        ->and($conversation->team_id)->toBe($bot->default_team_id)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->priority)->toBe(ConversationPriority::Normal)
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and($conversation->unread_count)->toBe(1)
        ->and($message->direction)->toBe(MessageDirection::Incoming)
        ->and($message->message_type)->toBe(MessageType::Text)
        ->and($message->content)->toBe('Bonjour, quand arrive le prochain lot ?')
        ->and($message->sender_participant_id)->toBe($andry->id)
        ->and($message->telegram_chat_id)->toBe($chat->id)
        ->and($message->telegram_message_id)->toBe(401)
        ->and($message->raw_payload)->toEqual(telegramUpdate('group_text_revendeurs')['message'])
        ->and(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Processed);
});

it('gives a basic group its own chat, conversation and message', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    receiveTelegramUpdate($bot, 'group_text_livreurs');

    $livreurs = groupChat(-400000001);
    expect($livreurs->type)->toBe(ChatType::Group)
        ->and(Conversation::query()->count())->toBe(2)
        ->and(Conversation::query()->where('telegram_chat_id', $livreurs->id)->sole()->messages()->sole()->content)
        ->toBe('Tournée de Tamatave terminée.');
});

it('records a group update received twice only once', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    expect(Message::query()->count())->toBe(1)
        ->and(TelegramUpdate::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('refuses the same Telegram message twice in one group chat in the database', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    $existing = Message::query()->sole();

    Message::query()->forceCreate([
        'conversation_id' => $existing->conversation_id,
        'telegram_chat_id' => $existing->telegram_chat_id,
        'telegram_message_id' => $existing->telegram_message_id,
        'direction' => 'incoming',
        'message_type' => 'text',
    ]);
})->throws(UniqueConstraintViolationException::class);

it('refreshes the group title without a second conversation or message', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    receiveTelegramUpdate($bot, 'group_new_title');

    expect(groupChat(-1001000000002)->title)->toBe('Revendeurs Tana Nord')
        ->and(TelegramChat::query()->count())->toBe(1)
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('applies the common conversation rules to a group: reopen, unread, last message date', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    Conversation::query()->update(['status' => ConversationStatus::Closed]);

    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery');

    $conversation = Conversation::query()->sole();
    expect($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->unread_count)->toBe(2)
        ->and($conversation->last_message_at?->equalTo(utc(1766041060)))->toBeTrue();
});

it('keeps the latest date when group updates arrive out of order', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery');
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    $conversation = Conversation::query()->sole();
    expect($conversation->unread_count)->toBe(2)
        ->and($conversation->last_message_at?->equalTo(utc(1766041060)))->toBeTrue();
});

it('links a reply thread of a plain supergroup to the group conversation and to its message', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    receiveTelegramUpdate($bot, 'supergroup_reply_thread');

    $original = Message::query()->where('telegram_message_id', 401)->sole();
    $reply = Message::query()->where('telegram_message_id', 405)->sole();
    expect(Conversation::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->telegram_message_thread_id)->toBeNull()
        ->and($reply->conversation_id)->toBe($original->conversation_id)
        ->and($reply->reply_to_message_id)->toBe($original->id);
});

it('stores the 2.2 group text of another chat in its own conversation', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text');

    expect(Conversation::query()->sole()->chat->telegram_chat_id)->toBe(-1001000000001)
        ->and(Message::query()->sole()->telegram_message_id)->toBe(301);
});

it('does not dispatch MessageReceived for service messages, member updates or topic creation', function (string $fixture) {
    Event::fake([MessageReceived::class]);
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    Event::assertDispatchedTimes(MessageReceived::class, 1);
    $before = Conversation::query()->sole()->only(['status', 'unread_count', 'last_message_at']);

    receiveTelegramUpdate($bot, $fixture);

    Event::assertDispatchedTimes(MessageReceived::class, 1);
    expect(TelegramUpdate::query()->latest('id')->firstOrFail()->status)->toBe(UpdateStatus::Processed)
        ->and(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->where('telegram_chat_id', groupChat(-1001000000002)->id)->sole()->only(['status', 'unread_count', 'last_message_at']))
        ->toEqual($before);
})->with([
    'group_new_title',
    'group_new_members',
    'group_left_member',
    'my_chat_member_kicked',
    'chat_member_promoted',
]);

it('does not dispatch MessageReceived for a topic creation or a private pin', function (string $fixture) {
    Event::fake([MessageReceived::class]);
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, $fixture);

    Event::assertNotDispatched(MessageReceived::class);
    expect(Message::query()->count())->toBe(0)
        ->and(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Processed);
})->with(['forum_topic_created_livraisons', 'forum_topic_edited_livraisons', 'private_pinned', 'group_migrate_to']);

it('records a service message of a private chat without a message or an unread', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'private_text');

    receiveTelegramUpdate($bot, 'private_pinned');

    $conversation = Conversation::query()->sole();
    expect(Message::query()->count())->toBe(1)
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and(TelegramUpdate::query()->where('update_id', 900000122)->sole()->status)->toBe(UpdateStatus::Processed);
});

it('keeps a service message without text out of the unsupported messages for any listed service key', function (string $key) {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery', function (array $update) use ($key): array {
        unset($update['update_id'], $update['message']['text']);
        $update['update_id'] = 900000999;
        $update['message'][$key] = true;

        return $update;
    });

    expect(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
})->with(array_map(
    fn (string $key): array => [$key],
    array_values(array_diff(TelegramMessage::SERVICE_KEYS, ['new_chat_members', 'left_chat_member'])),
));

it('lists the service fields of the Bot API that must never become a message', function () {
    expect(TelegramMessage::SERVICE_KEYS)->toContain(
        'proximity_alert_triggered', 'giveaway_created', 'giveaway_completed', 'giveaway_winners', 'paid_message_price_changed',
        'checklist_tasks_done', 'checklist_tasks_added', 'users_shared', 'chat_shared', 'connected_website',
        'successful_payment', 'refunded_payment', 'web_app_data', 'boost_added', 'chat_background_set',
        'video_chat_scheduled', 'video_chat_started', 'video_chat_ended', 'video_chat_participants_invited',
        'message_auto_delete_timer_changed', 'write_access_allowed',
    );
});

it('still stores an unlisted non-text message as unsupported', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs', function (array $update): array {
        unset($update['message']['text']);
        $update['message']['game'] = ['title' => 'x'];

        return $update;
    });

    expect(Message::query()->sole()->message_type)->toBe(MessageType::Unsupported)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('records a group migration as a new chat and conversation without reconciliation', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_livreurs');
    receiveTelegramUpdate($bot, 'group_migrate_to');
    receiveTelegramUpdate($bot, 'group_migrated_text');

    $old = groupChat(-400000001);
    $new = groupChat(-1001000000004);
    expect(Conversation::query()->where('telegram_chat_id', $old->id)->sole()->messages()->count())->toBe(1)
        ->and(Conversation::query()->where('telegram_chat_id', $new->id)->sole()->messages()->count())->toBe(1)
        ->and($new->type)->toBe(ChatType::Supergroup)
        ->and(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(3);
});

it('records the joining of a member without a message, and keeps the conversation as it was', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    Conversation::query()->update(['status' => ConversationStatus::Closed]);

    receiveTelegramUpdate($bot, 'group_new_members');

    $lova = TelegramParticipant::query()->where('telegram_user_id', 5000000003)->sole();
    $member = TelegramChatMember::query()->where('telegram_participant_id', $lova->id)->sole();
    $conversation = Conversation::query()->sole();
    expect($lova->first_name)->toBe('Lova')
        ->and($member->status)->toBe(ChatMemberStatus::Member)
        ->and($member->joined_at?->utc()->toIso8601ZuluString())->toBe('2025-12-18T07:11:40Z')
        ->and($member->left_at)->toBeNull()
        ->and(Message::query()->count())->toBe(1)
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->status)->toBe(ConversationStatus::Closed);
});

it('keeps a message that carries text even when it also carries a service field', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs', function (array $update): array {
        $update['message']['write_access_allowed'] = (object) [];

        return $update;
    });

    expect(Message::query()->sole()->content)->toBe('Bonjour, quand arrive le prochain lot ?')
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});
