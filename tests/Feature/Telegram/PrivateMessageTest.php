<?php

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use App\Jobs\Telegram\FetchTelegramAttachment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

const PM_SECRET = 'private-message-secret-0123456789';

beforeEach(function () {
    Queue::fake([FetchTelegramAttachment::class]);
});

function sendUpdate(TelegramBot $bot, string $fixture): void
{
    postTelegramUpdate($bot, telegramUpdate($fixture), PM_SECRET)->assertOk();
}

it('records a private text message with its author, chat and UTC date', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_text');

    $andry = TelegramParticipant::query()->where('telegram_user_id', 5000000001)->sole();
    expect($andry->first_name)->toBe('Andry')
        ->and($andry->username)->toBe('andry_r')
        ->and($andry->language_code)->toBe('fr')
        ->and($andry->is_bot)->toBeFalse();

    $chat = TelegramChat::query()->sole();
    expect($chat->telegram_bot_id)->toBe($bot->id)
        ->and($chat->telegram_chat_id)->toBe(5000000001)
        ->and($chat->type)->toBe(ChatType::Private);

    $message = Message::query()->sole();
    expect($message->direction)->toBe(MessageDirection::Incoming)
        ->and($message->message_type)->toBe(MessageType::Text)
        ->and($message->content)->toBe("Bonjour, ma commande n'est pas arrivée.")
        ->and($message->telegram_message_id)->toBe(101)
        ->and($message->telegram_chat_id)->toBe($chat->id)
        ->and($message->sender_participant_id)->toBe($andry->id)
        ->and($message->telegram_date?->utc()->toIso8601ZuluString())->toBe('2025-12-18T06:40:00Z')
        ->and($message->raw_payload)->toEqual(telegramUpdate('private_text')['message']);
});

it('marks a processed update as processed with its date and no error', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_text');

    $update = TelegramUpdate::query()->sole();
    expect($update->status)->toBe(UpdateStatus::Processed)
        ->and($update->processed_at)->not->toBeNull()
        ->and($update->error_message)->toBeNull()
        ->and($update->attempts)->toBe(1);
});

it('refuses the same Telegram message twice in one chat in the database', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');
    $existing = Message::query()->sole();

    Message::query()->forceCreate([
        'conversation_id' => $existing->conversation_id,
        'telegram_chat_id' => $existing->telegram_chat_id,
        'telegram_message_id' => $existing->telegram_message_id,
        'direction' => 'incoming',
        'message_type' => 'text',
    ]);
})->throws(UniqueConstraintViolationException::class);

it('allows several messages without a Telegram id in one chat', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');
    $existing = Message::query()->sole();

    foreach (['one', 'two'] as $note) {
        Message::query()->forceCreate([
            'conversation_id' => $existing->conversation_id,
            'telegram_chat_id' => $existing->telegram_chat_id,
            'telegram_message_id' => null,
            'direction' => 'internal',
            'message_type' => 'text',
            'content' => $note,
        ]);
    }

    expect(Message::query()->count())->toBe(3);
});

it('refuses two conversations for one chat with a null thread id in the database', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');
    $conversation = Conversation::query()->sole();

    Conversation::query()->forceCreate([
        'telegram_chat_id' => $conversation->telegram_chat_id,
        'telegram_message_thread_id' => null,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('keeps one conversation per chat and one per bot', function () {
    $botA = telegramBotWithSecret(PM_SECRET);
    $botB = telegramBotWithSecret(PM_SECRET);

    sendUpdate($botA, 'private_text');
    sendUpdate($botA, 'private_text_second');
    sendUpdate($botB, 'private_text');

    expect(Conversation::query()->count())->toBe(2)
        ->and(TelegramChat::query()->count())->toBe(2)
        ->and(TelegramParticipant::query()->count())->toBe(1);

    $conversationA = Conversation::query()->whereHas('chat', fn ($q) => $q->where('telegram_bot_id', $botA->id))->sole();
    $conversationB = Conversation::query()->whereHas('chat', fn ($q) => $q->where('telegram_bot_id', $botB->id))->sole();
    expect($conversationA->messages()->count())->toBe(2)
        ->and($conversationB->messages()->count())->toBe(1);
});

it('creates the conversation in the default team, open, normal, unassigned', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_text');

    $conversation = Conversation::query()->sole();
    expect($conversation->team_id)->toBe($bot->default_team_id)
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->priority)->toBe(ConversationPriority::Normal)
        ->and($conversation->telegram_message_thread_id)->toBeNull()
        // La réception ne passe pas par le service d'affectation : aucune ligne d'affectation (R26, INV-7).
        ->and(DB::table('conversation_assignments')->count())->toBe(0);
});

it('reopens a closed conversation on a new incoming message', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');
    Conversation::query()->update(['status' => ConversationStatus::Closed]);

    sendUpdate($bot, 'private_text_second');

    expect(Conversation::query()->sole()->status)->toBe(ConversationStatus::Open);
});

it('counts unread messages and keeps the date of the last message', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    foreach (['private_text', 'private_text_second', 'private_text_third'] as $fixture) {
        sendUpdate($bot, $fixture);
    }

    $conversation = Conversation::query()->sole();
    expect($conversation->unread_count)->toBe(3)
        ->and($conversation->last_message_at?->equalTo(CarbonImmutable::createFromTimestampUTC(1766040120)))->toBeTrue();
});

it('keeps the latest date when updates arrive out of order', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_text_third');
    sendUpdate($bot, 'private_text');

    $conversation = Conversation::query()->sole();
    expect($conversation->unread_count)->toBe(2)
        ->and($conversation->last_message_at?->equalTo(CarbonImmutable::createFromTimestampUTC(1766040120)))->toBeTrue();
});

it('links a reply to a known message and stores a reply to an unknown one without link', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');
    sendUpdate($bot, 'private_reply_known');
    sendUpdate($bot, 'private_reply_unknown');

    $original = Message::query()->where('telegram_message_id', 101)->sole();
    $known = Message::query()->where('telegram_message_id', 104)->sole();
    $unknown = Message::query()->where('telegram_message_id', 105)->sole();

    expect($known->reply_to_message_id)->toBe($original->id)
        ->and($unknown->reply_to_message_id)->toBeNull()
        ->and($unknown->content)->toBe('Je réponds à un ancien message.');
});

it('stores a private sticker with its type, no content, one attachment and unread', function () {
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_sticker');

    $message = Message::query()->sole();
    expect($message->direction)->toBe(MessageDirection::Incoming)
        ->and($message->message_type)->toBe(MessageType::Sticker)
        ->and($message->content)->toBeNull()
        ->and($message->attachments()->count())->toBe(1)
        ->and(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('lands a private message with a thread id in the single conversation of the chat', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');

    sendUpdate($bot, 'private_thread');

    $conversation = Conversation::query()->sole();
    expect($conversation->telegram_message_thread_id)->toBeNull()
        ->and($conversation->messages()->count())->toBe(2);
});

it('refreshes the participant name and username on every message (R08)', function () {
    $bot = telegramBotWithSecret(PM_SECRET);
    sendUpdate($bot, 'private_text');

    $renamed = telegramUpdate('private_text_second');
    $renamed['message']['from']['username'] = 'andry_new';
    $renamed['message']['from']['first_name'] = 'Andry R.';
    postTelegramUpdate($bot, $renamed, PM_SECRET)->assertOk();

    $andry = TelegramParticipant::query()->sole();
    expect($andry->username)->toBe('andry_new')
        ->and($andry->first_name)->toBe('Andry R.');
});

it('dispatches MessageReceived once, after commit, with identifiers only', function () {
    Event::fake([MessageReceived::class]);
    $bot = telegramBotWithSecret(PM_SECRET);

    sendUpdate($bot, 'private_text');

    $message = Message::query()->sole();
    Event::assertDispatchedTimes(MessageReceived::class, 1);
    Event::assertDispatched(MessageReceived::class, fn (MessageReceived $event) => $event->messageId === $message->id
        && $event->conversationId === $message->conversation_id);
    expect(MessageReceived::class)->toImplement(ShouldDispatchAfterCommit::class)
        ->and(array_keys(get_object_vars(new MessageReceived(1, 2))))->toBe(['messageId', 'conversationId']);
});
