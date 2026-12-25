<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Messages\Events\NoteAdded;
use App\Domain\Messages\Models\Message;
use App\Domain\Notifications\Models\Notification;
use App\Jobs\Notifications\CreateUserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Mentions d'une note interne (E05-REQ-25, 27, 29, Q64, Q74). Fixture
 * `assignmentTickets()` : S = conversation `S-open` de Support, auteur Hery.
 */

beforeEach(function () {
    $this->data = assignmentTickets();
    $this->fanja = $this->data['users']['fanja'];
    $this->conversation = $this->data['conversations']['S-open'];
    $this->actingAs($this->data['users']['agent']);
});

/**
 * Props des messages du fil ouvert.
 *
 * @return list<array<string, mixed>>
 */
function mentionThread(): array
{
    return inertiaGet(route('conversations.show', test()->conversation))->assertOk()->json('props.thread.messages');
}

/** Rien n'est enregistré, ni publié. */
function expectNothingStored(): void
{
    expect(Message::query()->count())->toBe(0)
        ->and(Mention::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0)
        ->and(Notification::query()->count())->toBe(0);
}

it('records the account, position and length, and keeps a typed « @ » as text (E05-REQ-25)', function () {
    $text = '👍 Vois avec @Fanja, @inconnu';

    storeNote($this->conversation, ['content' => $text, 'mentions' => [['user_id' => $this->fanja->id, 'offset' => 13, 'length' => 6]]])
        ->assertRedirect()->assertSessionHasNoErrors();

    $note = Message::query()->sole();
    $row = Mention::query()->sole();

    expect($note->content)->toBe($text)
        ->and($row->message_id)->toBe($note->id)
        ->and($row->ticket_comment_id)->toBeNull()
        ->and($row->mentioned_telegram_user_id)->toBeNull()
        ->and($row->mention_type->value)->toBe('internal')
        ->and(storedMentions())->toBe([[$this->fanja->id, 13, 6]]);

    [$shown] = mentionThread();
    expect($shown['content'])->toBe($text)
        ->and($shown['mentions'])->toBe([['offset' => 13, 'length' => 6]]);
});

it('stores the position in the text as saved, once spaces and invisible characters are trimmed (E05-REQ-25)', function () {
    $trimmed = '👍 Vois avec @Fanja';

    storeNote($this->conversation, [
        'content' => "\u{200B}\u{FEFF}\n  {$trimmed} \u{200E}\n",
        'mentions' => [mentionEntry($this->fanja, $trimmed)],
    ])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($trimmed)
        ->and(storedMentions())->toBe([[$this->fanja->id, 13, 6]]);
});

it('keeps the text without a mention when its text was altered (E05-REQ-25)', function (string $text, int $offset, int $length) {
    storeNote($this->conversation, ['content' => $text, 'mentions' => [['user_id' => $this->fanja->id, 'offset' => $offset, 'length' => $length]]])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($text)
        ->and(Mention::query()->count())->toBe(0)
        ->and(Notification::query()->count())->toBe(0);
})->with([
    'cut name' => ['@Fan', 0, 6],
    'longer name' => ['@Fanjaa', 0, 6],
    'glued to a word' => ['x@Fanja', 1, 6],
    'past the end' => ['@Fanja', 20, 6],
    'inside a surrogate pair' => ['👍@Fanja', 1, 6],
    'wrong length' => ['@Fanja ici', 0, 8],
]);

it('keeps plain text when the colleague was renamed meanwhile (E05-REQ-25)', function () {
    $text = 'Vois avec @Fanja';
    $entry = mentionEntry($this->fanja, $text);
    $this->fanja->forceFill(['name' => 'Fanja Rabe'])->save();

    storeNote($this->conversation, ['content' => $text, 'mentions' => [$entry]])->assertSessionHasNoErrors();

    expect(Message::query()->sole()->content)->toBe($text)->and(Mention::query()->count())->toBe(0);
});

it('records only the chosen account of two names that share a prefix (E05-REQ-25)', function () {
    $longer = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Fanja R.']);
    $this->data['teams']['Support']->members()->attach($longer);
    $text = 'Vois avec @Fanja R.';

    storeNote($this->conversation, ['content' => $text, 'mentions' => [mentionEntry($longer, $text)]])->assertSessionHasNoErrors();

    expect(storedMentions())->toBe([[$longer->id, 10, 9]]);
});

it('records the first of two entries on the same text only (E05-REQ-25)', function () {
    $text = 'Vois avec @Fanja';
    $entry = mentionEntry($this->fanja, $text);

    storeNote($this->conversation, ['content' => $text, 'mentions' => [$entry, $entry]])->assertSessionHasNoErrors();

    expect(storedMentions())->toBe([[$this->fanja->id, 10, 6]])
        ->and(notificationTypes($this->fanja))->toBe(['conversation.mentioned']);
});

it('adds the note as before without any mention (E05-REQ-25)', function (array $payload) {
    Event::fake([ColleaguesMentioned::class]);

    storeNote($this->conversation, ['content' => 'Vois avec @Fanja', ...$payload])->assertSessionHasNoErrors();

    expect(Message::query()->count())->toBe(1)->and(Mention::query()->count())->toBe(0);
    Event::assertNotDispatched(ColleaguesMentioned::class);
})->with([
    'key absent' => [[]],
    'null' => [['mentions' => null]],
    'empty' => [['mentions' => []]],
]);

it('returns a hostile text and a hostile name verbatim, never as markup (E05-REQ-25)', function () {
    $zed = User::factory()->withRole(RoleName::Agent)->create(['name' => '<b>Zed</b>']);
    $this->data['teams']['Support']->members()->attach($zed);
    $text = '<img src=x onerror=alert(1)> @<b>Zed</b> & « ok »';

    storeNote($this->conversation, ['content' => $text, 'mentions' => [mentionEntry($zed, $text)]])->assertSessionHasNoErrors();

    [$shown] = mentionThread();
    expect($shown['content'])->toBe($text)
        ->and($shown['mentions'])->toBe([['offset' => 29, 'length' => 11]])
        ->and(mentionableNames($this->conversation))->toContain('<b>Zed</b>');
});

it('refuses a forged account with one sentence for every case, and stores nothing (E05-REQ-27)', function (string $who) {
    Event::fake([NoteAdded::class, ColleaguesMentioned::class]);
    $id = $who === 'unknown' ? 999999 : $this->data['users'][$who]->id;

    storeNote($this->conversation, ['content' => 'Vois', 'mentions' => [['user_id' => $id, 'offset' => 0, 'length' => 4]]])
        ->assertStatus(302)
        ->assertSessionHasErrors(['mentions' => "Ce collègue n'a pas accès à cet élément."]);

    expectNothingStored();
    Event::assertNotDispatched(NoteAdded::class);
    Event::assertNotDispatched(ColleaguesMentioned::class);
})->with(['intervenant', 'lova', 'ancien', 'unknown', 'agent']);

it('refuses the whole note for one bad account among good ones (E05-REQ-27)', function () {
    $text = '@Fanja et @Ivan Intervenant';

    storeNote($this->conversation, ['content' => $text, 'mentions' => [
        mentionEntry($this->fanja, $text),
        mentionEntry($this->data['users']['intervenant'], $text),
    ]])->assertSessionHasErrors(['mentions' => "Ce collègue n'a pas accès à cet élément."]);

    expectNothingStored();
});

it('never lets an altered text hide a forged account (E05-REQ-27)', function () {
    storeNote($this->conversation, ['content' => 'Rien', 'mentions' => [['user_id' => $this->data['users']['intervenant']->id, 'offset' => 50, 'length' => 2]]])
        ->assertSessionHasErrors('mentions');

    expectNothingStored();
});

it('refuses a malformed list with the same sentence and no server error (E05-REQ-27)', function (Closure $mentions) {
    storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => $mentions($this->fanja->id)])
        ->assertStatus(302)
        ->assertSessionHasErrors(['mentions' => "Ce collègue n'a pas accès à cet élément."]);

    expectNothingStored();
})->with([
    'a string' => [fn (int $id) => 'Fanja'],
    'not a list' => [fn (int $id) => ['a' => ['user_id' => $id, 'offset' => 0, 'length' => 6]]],
    'entry not an array' => [fn (int $id) => [$id]],
    'id abc' => [fn (int $id) => [['user_id' => 'abc', 'offset' => 0, 'length' => 6]]],
    'id -1' => [fn (int $id) => [['user_id' => -1, 'offset' => 0, 'length' => 6]]],
    'id of 20 digits' => [fn (int $id) => [['user_id' => '12345678901234567890', 'offset' => 0, 'length' => 6]]],
    'id with a NUL byte' => [fn (int $id) => [['user_id' => "{$id}\0", 'offset' => 0, 'length' => 6]]],
    'negative offset' => [fn (int $id) => [['user_id' => $id, 'offset' => -1, 'length' => 6]]],
    'length 0' => [fn (int $id) => [['user_id' => $id, 'offset' => 0, 'length' => 0]]],
    'missing key' => [fn (int $id) => [['user_id' => $id, 'offset' => 0]]],
    'float offset' => [fn (int $id) => [['user_id' => $id, 'offset' => 0.5, 'length' => 6]]],
]);

it('refuses 21 entries, even of the same colleague, and accepts 20 (E05-REQ-27)', function () {
    $text = implode(' ', array_fill(0, 21, '@Fanja'));
    $entries = array_map(fn (int $i): array => ['user_id' => $this->fanja->id, 'offset' => $i * 7, 'length' => 6], range(0, 20));

    storeNote($this->conversation, ['content' => $text, 'mentions' => $entries])
        ->assertSessionHasErrors(['mentions' => 'Mentionnez 20 collègues au plus.']);
    expectNothingStored();

    storeNote($this->conversation, ['content' => $text, 'mentions' => array_slice($entries, 0, 20)])->assertSessionHasNoErrors();
    expect(Mention::query()->count())->toBe(20)
        ->and(notificationTypes($this->fanja))->toBe(['conversation.mentioned']);
});

it('checks the rights before any colleague (E05-REQ-27)', function () {
    $payload = ['content' => 'x', 'mentions' => [['user_id' => 999999, 'offset' => 0, 'length' => 1]]];

    $this->actingAs($this->data['users']['observer']);
    storeNote($this->conversation, $payload)->assertForbidden();

    $this->actingAs($this->fanja);
    DB::flushQueryLog();
    DB::enableQueryLog();
    storeNote($this->data['conversations']['L-free'], $payload)->assertNotFound()->assertSessionMissing('errors');
    $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
    DB::disableQueryLog();

    expect($queries)->not->toContain('"users"."id" !=');
    expectNothingStored();
});

it('leaves nothing behind when the history or the mention cannot be written (E05-REQ-25)', function (string $failing) {
    Event::fake([NoteAdded::class, ColleaguesMentioned::class]);
    Queue::fake();

    $failing === 'history'
        ? $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'))
        : Mention::creating(function (): never {
            throw new RuntimeException('mentions down');
        });

    storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertStatus(500);

    expectNothingStored();
    Event::assertNotDispatched(NoteAdded::class);
    Event::assertNotDispatched(ColleaguesMentioned::class);
    Queue::assertNothingPushed();
})->with(['history', 'mention']);

it('queues the notification only, on the default queue, and sends nothing (E05-REQ-29)', function () {
    Queue::fake();

    storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertSessionHasNoErrors();
    storeTicketComment($this->data['tickets']['T'], ['body' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertSessionHasNoErrors();

    Queue::assertPushedOn('default', CreateUserNotification::class);
    Queue::assertCount(2);
    Queue::assertPushed(CreateUserNotification::class, 2);
    Http::assertNothingSent();
});

it('sends the next reply exactly as before, without entities (E05-REQ-29)', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $conversation->forceFill(['team_id' => $this->data['teams']['Support']->id])->save();
    $admin = $this->data['users']['admin'];
    $this->actingAs($admin);

    storeNote($conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertSessionHasNoErrors();
    storeReply($conversation, ['content' => 'Bonjour @Fanja'])->assertRedirect();

    Http::assertSentCount(1);
    Http::assertSent(function ($request): bool {
        expect($request->data())->toBe(['chat_id' => 5550001, 'text' => 'Bonjour @Fanja']);

        return true;
    });
});

it('guards the shape of a mention in the database (R18)', function (array $row) {
    storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]]);
    $valid = (array) DB::table('message_mentions')->first();
    unset($valid['id']);
    $valid['offset'] = 100;

    expect(fn () => DB::transaction(fn () => DB::table('message_mentions')->insert([...$valid, ...$row])))
        ->toThrow(QueryException::class);
})->with([
    'no parent' => [['message_id' => null]],
    'internal without account' => [['mentioned_user_id' => null]],
    'internal with a Telegram id' => [['mentioned_telegram_user_id' => 5]],
    'Telegram with an account' => [['mention_type' => 'telegram', 'mentioned_telegram_user_id' => 5]],
    'unknown type' => [['mention_type' => 'team']],
    'negative offset' => [['offset' => -1]],
    'no length' => [['length' => 0]],
    'same position twice' => [['offset' => 0]],
]);

it('reads the thread with the same number of queries for 1 and 10 notes with mentions', function () {
    $note = fn () => storeNote($this->conversation, ['content' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertSessionHasNoErrors();
    $url = route('conversations.show', $this->conversation);

    $note();
    $one = countQueries($url);
    foreach (range(1, 9) as $ignored) {
        $note();
    }

    expect(countQueries($url))->toBe($one)
        ->and(array_column(mentionThread(), 'mentions'))->toHaveCount(10);
});
