<?php

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Enums\UpdateStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Telegram\Models\TelegramUpdate;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

function participantByTelegramId(int $id): TelegramParticipant
{
    return TelegramParticipant::query()->where('telegram_user_id', $id)->sole();
}

function memberOf(int $telegramChatId, int $telegramUserId): TelegramChatMember
{
    return TelegramChatMember::query()
        ->whereHas('chat', fn ($q) => $q->where('telegram_chat_id', $telegramChatId))
        ->whereHas('participant', fn ($q) => $q->where('telegram_user_id', $telegramUserId))
        ->sole();
}

function isoUtc(?CarbonImmutable $date): ?string
{
    return $date?->utc()->toIso8601ZuluString();
}

it('keeps one participant for the same identity in two groups, with one member row per group', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    receiveTelegramUpdate($bot, 'group_text_livreurs');

    expect(TelegramParticipant::query()->count())->toBe(1)
        ->and(TelegramChat::query()->count())->toBe(2)
        ->and(TelegramChatMember::query()->count())->toBe(2)
        ->and(Message::query()->pluck('sender_participant_id')->unique()->count())->toBe(1);
});

it('refuses a second participant with the same Telegram id in the database', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    TelegramParticipant::query()->forceCreate(['telegram_user_id' => 5000000001]);
})->throws(UniqueConstraintViolationException::class);

it('follows a username change on the same participant', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    $first = participantByTelegramId(5000000001);
    $this->travel(1)->hours();

    receiveTelegramUpdate($bot, 'group_text_new_username');

    $andry = participantByTelegramId(5000000001);
    expect(TelegramParticipant::query()->count())->toBe(1)
        ->and($andry->id)->toBe($first->id)
        ->and($andry->username)->toBe('andry_tana')
        ->and($andry->updated_from_telegram_at?->greaterThan($first->updated_from_telegram_at))->toBeTrue();
});

it('keeps the language of a participant when an update does not carry it', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery');
    expect(participantByTelegramId(5000000002)->language_code)->toBe('fr');

    receiveTelegramUpdate($bot, 'chat_member_promoted');

    $hery = participantByTelegramId(5000000002);
    $member = memberOf(-1001000000002, 5000000002);
    expect($hery->language_code)->toBe('fr')
        ->and($hery->username)->toBe('hery_rk')
        ->and($member->status)->toBe(ChatMemberStatus::Administrator)
        ->and($member->joined_at)->toBeNull()
        ->and($member->left_at)->toBeNull();
});

it('replaces the language when an update carries a new one', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery');

    receiveTelegramUpdate($bot, 'group_text_revendeurs_hery', function (array $update): array {
        $update['update_id'] = 900000997;
        $update['message']['message_id'] = 497;
        $update['message']['from']['language_code'] = 'en';

        return $update;
    });

    expect(participantByTelegramId(5000000002)->language_code)->toBe('en');
});

it('makes a writer a member once, without arrival or departure dates', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    receiveTelegramUpdate($bot, 'group_text_new_username');

    $member = memberOf(-1001000000002, 5000000001);
    expect(TelegramChatMember::query()->count())->toBe(1)
        ->and($member->status)->toBe(ChatMemberStatus::Member)
        ->and($member->joined_at)->toBeNull()
        ->and($member->left_at)->toBeNull();

    TelegramChatMember::query()->forceCreate([
        'telegram_chat_id' => $member->telegram_chat_id,
        'telegram_participant_id' => $member->telegram_participant_id,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('does not record a member for a private writer', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'private_text');

    expect(TelegramChatMember::query()->count())->toBe(0);
});

it('records the bot kicked then added back without touching the conversation', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');
    $conversationBefore = Conversation::query()->sole()->only(['status', 'unread_count', 'last_message_at']);

    receiveTelegramUpdate($bot, 'my_chat_member_kicked');

    $botMember = memberOf(-1001000000002, 7000000001);
    expect(participantByTelegramId(7000000001)->is_bot)->toBeTrue()
        ->and($botMember->status)->toBe(ChatMemberStatus::Kicked)
        ->and(isoUtc($botMember->left_at))->toBe('2025-12-18T07:07:40Z')
        ->and(Conversation::query()->sole()->only(['status', 'unread_count', 'last_message_at']))->toEqual($conversationBefore);

    receiveTelegramUpdate($bot, 'my_chat_member_added');

    $botMember = memberOf(-1001000000002, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Member)
        ->and($botMember->left_at)->toBeNull()
        ->and(isoUtc($botMember->joined_at))->toBe('2025-12-18T07:08:40Z')
        ->and(Conversation::query()->sole()->only(['status', 'unread_count', 'last_message_at']))->toEqual($conversationBefore)
        ->and(Message::query()->count())->toBe(1)
        ->and(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(3);
});

it('ignores an older member event that arrives after a newer one', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'my_chat_member_added');
    receiveTelegramUpdate($bot, 'my_chat_member_kicked');

    $botMember = memberOf(-1001000000002, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Member)
        ->and($botMember->left_at)->toBeNull()
        ->and(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(2);
});

it('creates the chat and the bot member, but no conversation, when the bot is added to a new group', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'my_chat_member_added');

    $botMember = memberOf(-1001000000002, 7000000001);
    expect(TelegramChat::query()->sole()->title)->toBe('Revendeurs Tana')
        ->and($botMember->status)->toBe(ChatMemberStatus::Member)
        ->and(isoUtc($botMember->joined_at))->toBe('2025-12-18T07:08:40Z')
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('records a bot blocked in a private chat and leaves its conversations alone', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'private_text');

    receiveTelegramUpdate($bot, 'my_chat_member_private_kicked');

    $botMember = memberOf(5000000001, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Kicked)
        ->and(isoUtc($botMember->left_at))->toBe('2025-12-18T07:09:40Z')
        ->and(Conversation::query()->sole()->unread_count)->toBe(1)
        ->and(Conversation::query()->sole()->status)->toBe(ConversationStatus::Open)
        ->and(TelegramChatMember::query()->count())->toBe(1);
});

it('ignores a member update of a channel without chat, participant or member', function (string $fixture) {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, $fixture);

    expect(TelegramUpdate::query()->sole()->status)->toBe(UpdateStatus::Ignored)
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChatMember::query()->count())->toBe(0);
})->with(['my_chat_member_channel']);

it('records the arrival of a member with the Telegram date, without a message', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_text_revendeurs');

    receiveTelegramUpdate($bot, 'group_new_members');

    $lova = memberOf(-1001000000002, 5000000003);
    expect($lova->status)->toBe(ChatMemberStatus::Member)
        ->and(isoUtc($lova->joined_at))->toBe('2025-12-18T07:11:40Z')
        ->and($lova->left_at)->toBeNull()
        ->and(Message::query()->count())->toBe(1);
});

it('records a departure then the comeback of a writer', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_new_members');

    receiveTelegramUpdate($bot, 'group_left_member');

    $lova = memberOf(-1001000000002, 5000000003);
    expect($lova->status)->toBe(ChatMemberStatus::Left)
        ->and(isoUtc($lova->left_at))->toBe('2025-12-18T07:12:40Z')
        ->and(Message::query()->count())->toBe(0);

    receiveTelegramUpdate($bot, 'group_text_lova');

    $lova = memberOf(-1001000000002, 5000000003);
    expect($lova->status)->toBe(ChatMemberStatus::Member)
        ->and($lova->left_at)->toBeNull()
        ->and($lova->joined_at)->toBeNull()
        ->and(Message::query()->sole()->content)->toBe('Je suis de retour.');
});

it('keeps a departed member absent when a message older than the departure arrives late', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_left_member');

    receiveTelegramUpdate($bot, 'group_text_lova', function (array $update): array {
        $update['message']['date'] = 1766041000;

        return $update;
    });

    $lova = memberOf(-1001000000002, 5000000003);
    expect($lova->status)->toBe(ChatMemberStatus::Left)
        ->and(isoUtc($lova->left_at))->toBe('2025-12-18T07:12:40Z')
        ->and(Message::query()->count())->toBe(1);
});

it('returns a member who rejoins after leaving with a new arrival date', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'group_new_members');
    receiveTelegramUpdate($bot, 'group_left_member');

    receiveTelegramUpdate($bot, 'group_new_members', function (array $update): array {
        $update['update_id'] = 900000996;
        $update['message']['message_id'] = 496;
        $update['message']['date'] = 1766042100;

        return $update;
    });

    $lova = memberOf(-1001000000002, 5000000003);
    expect($lova->status)->toBe(ChatMemberStatus::Member)
        ->and($lova->left_at)->toBeNull()
        ->and(isoUtc($lova->joined_at))->toBe('2025-12-18T07:15:00Z');
});

it('treats a restricted member who is not in the chat as absent, and one who is as present', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'chat_member_promoted', function (array $update): array {
        $update['chat_member']['new_chat_member']['status'] = 'restricted';
        $update['chat_member']['new_chat_member']['is_member'] = false;

        return $update;
    });

    $hery = memberOf(-1001000000002, 5000000002);
    expect($hery->status)->toBe(ChatMemberStatus::Restricted)
        ->and(isoUtc($hery->left_at))->toBe('2025-12-18T07:10:40Z');

    receiveTelegramUpdate($bot, 'chat_member_promoted', function (array $update): array {
        $update['update_id'] = 900000995;
        $update['chat_member']['date'] = 1766042100;
        $update['chat_member']['new_chat_member']['status'] = 'restricted';
        $update['chat_member']['new_chat_member']['is_member'] = true;

        return $update;
    });

    $hery = memberOf(-1001000000002, 5000000002);
    expect($hery->status)->toBe(ChatMemberStatus::Restricted)
        ->and($hery->left_at)->toBeNull()
        ->and(isoUtc($hery->joined_at))->toBe('2025-12-18T07:15:00Z');
});

it('records a chat_member update the same way as a my_chat_member one', function () {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'chat_member_promoted');

    $hery = memberOf(-1001000000002, 5000000002);
    expect($hery->status)->toBe(ChatMemberStatus::Administrator)
        ->and(isoUtc($hery->joined_at))->toBe('2025-12-18T07:10:40Z')
        ->and(Message::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0);
});

it('fails a member update with an unknown status after 3 worker runs and stores no member', function () {
    config(['queue.default' => 'database']);
    $bot = telegramBotWithSecret();
    $update = telegramUpdate('my_chat_member_kicked');
    $update['my_chat_member']['new_chat_member']['status'] = 'banned';
    postTelegramUpdate($bot, $update, 'test-webhook-secret-0123456789')->assertOk();

    runWorkerThreeTimes();

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Failed)
        ->and($row->error_message)->toBe('MalformedUpdate: my_chat_member.new_chat_member.status unknown')
        ->and(TelegramChatMember::query()->count())->toBe(0)
        ->and(TelegramChat::query()->count())->toBe(0);
});

it('fails a malformed member update with a sanitized error and writes nothing', function (Closure $break, string $error) {
    config(['queue.default' => 'database']);
    $bot = telegramBotWithSecret();
    postTelegramUpdate($bot, $break(telegramUpdate('my_chat_member_kicked')), 'test-webhook-secret-0123456789')->assertOk();

    runWorkerThreeTimes();

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Failed)
        ->and($row->attempts)->toBe(3)
        ->and($row->error_message)->toBe($error)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and((string) DB::table('failed_jobs')->value('exception'))->not->toContain('Revendeurs Tana')
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChatMember::query()->count())->toBe(0);
})->with([
    'no user' => [function (array $update): array {
        unset($update['my_chat_member']['new_chat_member']['user']);

        return $update;
    }, 'MalformedUpdate: my_chat_member.new_chat_member missing'],
    'no new_chat_member' => [function (array $update): array {
        unset($update['my_chat_member']['new_chat_member']);

        return $update;
    }, 'MalformedUpdate: my_chat_member.new_chat_member missing'],
    'no chat id' => [function (array $update): array {
        unset($update['my_chat_member']['chat']['id']);

        return $update;
    }, 'MalformedUpdate: my_chat_member.chat missing'],
    'no date' => [function (array $update): array {
        unset($update['my_chat_member']['date']);

        return $update;
    }, 'MalformedUpdate: my_chat_member.date missing'],
]);

it('fails a service message with a malformed member after 3 attempts and stores nothing', function () {
    config(['queue.default' => 'database']);
    $bot = telegramBotWithSecret();
    $update = telegramUpdate('group_new_members');
    $update['message']['new_chat_members'] = [['first_name' => 'Sans identifiant']];
    postTelegramUpdate($bot, $update, 'test-webhook-secret-0123456789')->assertOk();

    runWorkerThreeTimes();

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Failed)
        ->and($row->error_message)->toBe('MalformedUpdate: message.new_chat_members missing')
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(TelegramParticipant::query()->count())->toBe(0);
});

/**
 * Le bot ajouté comme administrateur : Telegram émet `my_chat_member` et un
 * message de service `new_chat_members`, à la même date.
 *
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function botAddedAsAdministratorSameDate(): array
{
    $memberUpdate = telegramUpdate('my_chat_member_added');
    $memberUpdate['my_chat_member']['new_chat_member']['status'] = 'administrator';

    $service = telegramUpdate('group_new_members');
    $service['message']['date'] = $memberUpdate['my_chat_member']['date'];
    $service['message']['new_chat_members'] = [$memberUpdate['my_chat_member']['new_chat_member']['user']];

    return [$memberUpdate, $service];
}

it('keeps the administrator status of the bot whichever of the same-date update and join message comes first', function (bool $memberFirst) {
    $bot = telegramBotWithSecret();
    [$memberUpdate, $service] = botAddedAsAdministratorSameDate();

    foreach ($memberFirst ? [$memberUpdate, $service] : [$service, $memberUpdate] as $update) {
        postTelegramUpdate($bot, $update, 'test-webhook-secret-0123456789')->assertOk();
    }

    $botMember = memberOf(-1001000000002, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Administrator)
        ->and($botMember->left_at)->toBeNull()
        ->and(isoUtc($botMember->joined_at))->toBe('2025-12-18T07:08:40Z')
        ->and(TelegramUpdate::query()->where('status', UpdateStatus::Processed->value)->count())->toBe(2);
})->with([true, false]);

it('keeps the kicked status of the bot whichever of the same-date update and removal message comes first', function (bool $memberFirst) {
    $bot = telegramBotWithSecret();
    $memberUpdate = telegramUpdate('my_chat_member_kicked');
    $service = telegramUpdate('group_left_member');
    $service['message']['date'] = $memberUpdate['my_chat_member']['date'];
    $service['message']['left_chat_member'] = $memberUpdate['my_chat_member']['new_chat_member']['user'];

    foreach ($memberFirst ? [$memberUpdate, $service] : [$service, $memberUpdate] as $update) {
        postTelegramUpdate($bot, $update, 'test-webhook-secret-0123456789')->assertOk();
    }

    $botMember = memberOf(-1001000000002, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Kicked)
        ->and(isoUtc($botMember->left_at))->toBe('2025-12-18T07:07:40Z');
})->with([true, false]);

it('lets a service message newer than the recorded date change the status', function () {
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'my_chat_member_kicked');

    receiveTelegramUpdate($bot, 'group_new_members', function (array $update): array {
        $update['message']['new_chat_members'] = [['id' => 7000000001, 'is_bot' => true, 'first_name' => 'Lantiban SAV']];

        return $update;
    });

    $botMember = memberOf(-1001000000002, 7000000001);
    expect($botMember->status)->toBe(ChatMemberStatus::Member)
        ->and($botMember->left_at)->toBeNull()
        ->and(isoUtc($botMember->joined_at))->toBe('2025-12-18T07:11:40Z');
});

it('ignores a member update of a chat of unknown or missing type, like a message', function (Closure $tweak) {
    $bot = telegramBotWithSecret();

    receiveTelegramUpdate($bot, 'my_chat_member_kicked', $tweak);

    $row = TelegramUpdate::query()->sole();
    expect($row->status)->toBe(UpdateStatus::Ignored)
        ->and($row->processed_at)->not->toBeNull()
        ->and(TelegramChat::query()->count())->toBe(0)
        ->and(TelegramParticipant::query()->count())->toBe(0)
        ->and(TelegramChatMember::query()->count())->toBe(0);
})->with([
    'unknown type' => [function (array $update): array {
        $update['my_chat_member']['chat']['type'] = 'sender';

        return $update;
    }],
    'missing type' => [function (array $update): array {
        unset($update['my_chat_member']['chat']['type']);

        return $update;
    }],
]);
