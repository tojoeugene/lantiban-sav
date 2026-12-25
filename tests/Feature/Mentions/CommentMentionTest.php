<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Tickets\Events\TicketCommentAdded;
use App\Domain\Tickets\Models\TicketComment;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * Mentions d'un commentaire de ticket (E05-REQ-25, 27, Q64, Q74). Fixture
 * `assignmentTickets()` : T = ticket de Support tenu par Hery, demandé par
 * l'administrateur ; auteur Hery.
 */

beforeEach(function () {
    resetTicketNumbers();
    $this->data = assignmentTickets();
    $this->fanja = $this->data['users']['fanja'];
    $this->ticket = $this->data['tickets']['T'];
    $this->actingAs($this->data['users']['agent']);
});

it('records a mention on the comment and shows its place, never the account (E05-REQ-25)', function () {
    $text = '👍 Vois avec @Fanja, @inconnu';

    storeTicketComment($this->ticket, ['body' => "  {$text}\n", 'mentions' => [mentionEntry($this->fanja, $text)]])
        ->assertRedirect()->assertSessionHasNoErrors();

    $comment = TicketComment::query()->sole();
    $row = Mention::query()->sole();

    expect($comment->body)->toBe($text)
        ->and($row->ticket_comment_id)->toBe($comment->id)
        ->and($row->message_id)->toBeNull()
        ->and(storedMentions())->toBe([[$this->fanja->id, 13, 6]]);

    $shown = inertiaGet(route('tickets.show', $this->ticket))->assertOk()->json('props.comments.0');
    expect($shown['body'])->toBe($text)
        ->and($shown['mentions'])->toBe([['offset' => 13, 'length' => 6]]);
});

it('accepts an intervenant who sees the ticket (E05-REQ-26)', function () {
    $ivan = $this->data['users']['intervenant'];
    $text = 'Vois avec @Ivan Intervenant';

    storeTicketComment($this->ticket, ['body' => $text, 'mentions' => [mentionEntry($ivan, $text)]])->assertSessionHasNoErrors();

    expect(storedMentions())->toBe([[$ivan->id, 10, 17]])
        ->and(notificationTypes($ivan))->toBe(['ticket.mentioned']);
});

it('refuses a forged account and stores nothing (E05-REQ-27)', function (string $who) {
    Event::fake([TicketCommentAdded::class, ColleaguesMentioned::class]);
    $id = $who === 'unknown' ? 999999 : $this->data['users'][$who]->id;

    storeTicketComment($this->ticket, ['body' => 'Vois', 'mentions' => [['user_id' => $id, 'offset' => 0, 'length' => 4]]])
        ->assertStatus(302)
        ->assertSessionHasErrors(['mentions' => "Ce collègue n'a pas accès à cet élément."]);

    expect(TicketComment::query()->count())->toBe(0)
        ->and(Mention::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0)
        ->and(Notification::query()->count())->toBe(0);
    Event::assertNotDispatched(TicketCommentAdded::class);
    Event::assertNotDispatched(ColleaguesMentioned::class);
})->with(['lova', 'ancien', 'unknown', 'agent']);

it('refuses a malformed or too long list on a comment too (E05-REQ-27)', function () {
    storeTicketComment($this->ticket, ['body' => 'x', 'mentions' => 'x'])
        ->assertSessionHasErrors(['mentions' => "Ce collègue n'a pas accès à cet élément."]);
    storeTicketComment($this->ticket, ['body' => 'x', 'mentions' => array_fill(0, 21, ['user_id' => $this->fanja->id, 'offset' => 0, 'length' => 6])])
        ->assertSessionHasErrors(['mentions' => 'Mentionnez 20 collègues au plus.']);

    expect(TicketComment::query()->count())->toBe(0);
});

it('checks the rights before any colleague: 403 for an observer, 404 outside the perimeter (E05-REQ-27)', function () {
    $payload = ['body' => 'x', 'mentions' => [['user_id' => 999999, 'offset' => 0, 'length' => 1]]];

    $this->actingAs($this->data['users']['observer']);
    storeTicketComment($this->ticket, $payload)->assertForbidden();

    $this->actingAs($this->data['users']['lova']);
    storeTicketComment($this->ticket, $payload)->assertNotFound()->assertSessionMissing('errors');

    expect(TicketComment::query()->count())->toBe(0);
});

it('leaves nothing behind when the history or the mention cannot be written', function (string $failing) {
    Event::fake([TicketCommentAdded::class, ColleaguesMentioned::class]);
    Queue::fake();

    $failing === 'history'
        ? $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'))
        : Mention::creating(function (): never {
            throw new RuntimeException('mentions down');
        });

    storeTicketComment($this->ticket, ['body' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertStatus(500);

    expect(TicketComment::query()->count())->toBe(0)->and(Mention::query()->count())->toBe(0);
    Event::assertNotDispatched(TicketCommentAdded::class);
    Event::assertNotDispatched(ColleaguesMentioned::class);
    Queue::assertNothingPushed();
})->with(['history', 'mention']);

it('reads the comments with the same number of queries for 1 and 10 with mentions', function () {
    $comment = fn () => storeTicketComment($this->ticket, ['body' => '@Fanja', 'mentions' => [mentionEntry($this->fanja, '@Fanja')]])->assertSessionHasNoErrors();
    $url = route('tickets.show', $this->ticket);

    $comment();
    $one = countQueries($url);
    foreach (range(1, 9) as $ignored) {
        $comment();
    }

    expect(countQueries($url))->toBe($one)
        ->and(inertiaGet($url)->json('props.comments'))->toHaveCount(10);
});
