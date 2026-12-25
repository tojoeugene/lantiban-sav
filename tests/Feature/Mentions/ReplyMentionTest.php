<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Notifications\Models\Notification;
use App\Jobs\Telegram\SendPendingMessages;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Mentions d'une réponse : contrôles et enregistrement (E05-REQ-31 à 34, Q65,
 * Q75). Fixture `mentionGroup()`.
 */

beforeEach(function () {
    Storage::fake('attachments');
    Queue::fake();
    $this->data = mentionGroup();
    $this->conversation = $this->data['conversation'];
    $this->andry = $this->data['andry'];
    $this->actingAs($this->data['agent']);
});

/** Ni message, ni fichier, ni mention, ni historique, ni job. */
function expectRefusedReply(): void
{
    expect(Message::query()->count())->toBe(0)
        ->and(Attachment::query()->count())->toBe(0)
        ->and(Mention::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0)
        ->and(Storage::disk('attachments')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
}

it('records the Telegram id, position and length, without any notification (E05-REQ-31)', function () {
    $text = 'Bonjour Andry et @lova_tana';

    storeReply($this->conversation, ['content' => $text, 'mentions' => [
        participantEntry($this->andry, $text, 'Andry'),
        participantEntry($this->data['lova'], $text, '@lova_tana'),
    ]])->assertRedirect()->assertSessionHasNoErrors();

    $reply = Message::query()->sole();
    $rows = Mention::query()->orderBy('id')->get();

    expect($reply->content)->toBe($text)
        ->and($rows->pluck('message_id')->unique()->all())->toBe([$reply->id])
        ->and($rows->pluck('mentioned_user_id')->unique()->all())->toBe([null])
        ->and(storedParticipantMentions())->toBe([[810002, 8, 5], [810001, 17, 10]])
        ->and(Notification::query()->count())->toBe(0);
    Queue::assertPushed(SendPendingMessages::class, 1);

    [$shown] = inertiaGet(route('conversations.show', $this->conversation))->json('props.thread.messages');
    expect($shown['mentions'])->toBe([['offset' => 8, 'length' => 5], ['offset' => 17, 'length' => 10]]);
});

it('records the position in the trimmed text, in UTF-16 units (E05-REQ-32)', function () {
    $trimmed = "👨‍👩‍👧 Merci\nAndry";

    storeReply($this->conversation, [
        'content' => "  \u{200B}{$trimmed} \n",
        'mentions' => [participantEntry($this->andry, $trimmed, 'Andry')],
    ])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($trimmed)
        ->and(storedParticipantMentions())->toBe([[810002, 15, 5]]);
});

it('accepts digit strings and CRLF from a FormData reply with a file (E05-REQ-31, 32)', function () {
    $sent = "Voici 👍\nAndry";
    $entry = array_map(strval(...), participantEntry($this->andry, $sent, 'Andry'));

    storeReply($this->conversation, [
        'content' => "Voici 👍\r\nAndry",
        'file' => uploadedFixture('pixel.png'),
        'reply_to' => '',
        'mentions' => [$entry],
    ])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($sent)
        ->and(storedParticipantMentions())->toBe([[810002, 9, 5]]);
});

it('leaves the line endings of a reply without mention as they are (E05-REQ-31)', function () {
    storeReply($this->conversation, ['content' => "Un\r\nDeux", 'mentions' => []])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe("Un\r\nDeux");
});

it('refuses who cannot be mentioned, and stores nothing (E05-REQ-34)', function (Closure $ids) {
    $text = 'Bonjour Andry';
    $entry = participantEntry($this->andry, $text, 'Andry');

    storeReply($this->conversation, [
        'content' => $text,
        'file' => uploadedFixture('pixel.png'),
        'mentions' => array_map(fn (int $id): array => [...$entry, 'participant_id' => $id], $ids->call($this)),
    ])->assertRedirect()->assertSessionHasErrors(['mentions' => 'Ce participant ne fait plus partie du groupe.']);

    expectRefusedReply();
})->with([
    'who left' => [fn (): array => [$this->data['zo']->id]],
    'the bot' => [fn (): array => [$this->data['bot']->id]],
    'the service account' => [fn (): array => [addGroupMember($this->conversation, ['telegram_user_id' => 777000])->id]],
    'a member of another group' => [function (): array {
        $chat = TelegramChatFactory::new()->group()->create();
        $other = ConversationFactory::new()->forChat($chat)->create();

        return [addGroupMember($other)->id];
    }],
    'unknown' => [fn (): array => [999999]],
    'one bad among good' => [fn (): array => [$this->andry->id, $this->data['zo']->id]],
]);

it('refuses any mention in a private chat (E05-REQ-34)', function () {
    $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $this->conversation->chat->telegram_bot_id]);
    $private = ConversationFactory::new()->forChat($chat)->state(['team_id' => $this->conversation->team_id])->create();
    $member = addGroupMember($private, ['first_name' => 'Rado']);

    storeReply($private, ['content' => 'Rado', 'mentions' => [participantEntry($member, 'Rado', 'Rado')]])
        ->assertSessionHasErrors(['mentions' => 'Ce participant ne fait plus partie du groupe.']);

    expectRefusedReply();
});

it('refuses a malformed mention without a server error (E05-REQ-34)', function (Closure $mentions) {
    storeReply($this->conversation, ['content' => 'Bonjour Andry', 'mentions' => $mentions($this->andry->id)])
        ->assertStatus(302)->assertSessionHasErrors(['mentions' => 'Ce participant ne fait plus partie du groupe.']);

    expectRefusedReply();
})->with([
    'a string' => [fn (int $id) => 'Andry'],
    'not a list' => [fn (int $id) => ['a' => ['participant_id' => $id, 'offset' => 8, 'length' => 5]]],
    'not an object' => [fn (int $id) => [$id]],
    'missing key' => [fn (int $id) => [['participant_id' => $id, 'offset' => 8]]],
    'colleague key' => [fn (int $id) => [['user_id' => $id, 'offset' => 8, 'length' => 5]]],
    'negative offset' => [fn (int $id) => [['participant_id' => $id, 'offset' => -1, 'length' => 5]]],
    'negative offset string' => [fn (int $id) => [['participant_id' => $id, 'offset' => '-1', 'length' => 5]]],
    'length 0' => [fn (int $id) => [['participant_id' => $id, 'offset' => 8, 'length' => 0]]],
    'decimal' => [fn (int $id) => [['participant_id' => $id, 'offset' => '8.5', 'length' => 5]]],
    '20-digit id' => [fn (int $id) => [['participant_id' => '12345678901234567890', 'offset' => 8, 'length' => 5]]],
]);

it('accepts 20 mentions and refuses 21 (E05-REQ-34)', function () {
    $entry = participantEntry($this->andry, 'Andry', 'Andry');

    storeReply($this->conversation, ['content' => 'Andry', 'mentions' => array_fill(0, 21, $entry)])
        ->assertSessionHasErrors(['mentions' => 'Mentionnez 20 participants au plus.']);
    expectRefusedReply();

    storeReply($this->conversation, ['content' => 'Andry', 'mentions' => array_fill(0, 20, $entry)])->assertSessionHasNoErrors();
    expect(storedParticipantMentions())->toHaveCount(1);
});

it('keeps plain text when the position or the text does not match (E05-REQ-34)', function (string $text, int $offset, int $length) {
    storeReply($this->conversation, ['content' => $text, 'mentions' => [['participant_id' => $this->andry->id, 'offset' => $offset, 'length' => $length]]])
        ->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($text)->and(Mention::query()->count())->toBe(0);
})->with([
    'shifted' => ['Bonjour Andry', 7, 5],
    'altered' => ['Bonjour Andri', 8, 5],
    'glued' => ['Bonjour Andrya', 8, 5],
    'past the end' => ['Andry', 40, 5],
]);

it('keeps plain text when the participant was renamed meanwhile (E05-REQ-34)', function () {
    $entry = participantEntry($this->andry, 'Andry', 'Andry');
    $this->andry->update(['first_name' => 'Andrianina']);

    storeReply($this->conversation, ['content' => 'Andry', 'mentions' => [$entry]])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe('Andry')->and(Mention::query()->count())->toBe(0);
});

it('refuses a display name preceded by « @ », which Telegram would read as another account (Q75)', function (string $text, int $offset, bool $rename) {
    $entry = ['participant_id' => $this->andry->id, 'offset' => $offset, 'length' => 5];

    if ($rename) {
        $this->andry->update(['first_name' => 'Andrianina']);
    }

    storeReply($this->conversation, ['content' => $text, 'file' => uploadedFixture('pixel.png'), 'mentions' => [$entry]])
        ->assertRedirect()->assertSessionHasErrors(['mentions' => 'Retirez le « @ » placé devant le nom mentionné.']);

    expectRefusedReply();
})->with([
    'alone' => ['@Andry', 1, false],
    'doubled' => ['Salut @@Andry', 8, false],
    'after an emoji and a new line' => ["👍\r\n@Andry", 4, false],
    'glued before' => ['x@Andry', 2, false],
    'renamed meanwhile' => ['@Andry', 1, true],
]);

it('accepts a username after « @ », and a name separated from it (Q75)', function () {
    $text = '@@lova_tana @ Andry';

    storeReply($this->conversation, ['content' => $text, 'mentions' => [
        participantEntry($this->data['lova'], $text, '@lova_tana'),
        participantEntry($this->andry, $text, 'Andry'),
    ]])->assertSessionHasNoErrors();

    expect(storedParticipantMentions())->toBe([[810001, 1, 10], [810002, 14, 5]]);
});
