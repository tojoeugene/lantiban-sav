<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketCommentAdded;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketComment;
use Database\Factories\TicketFactory;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/*
 * Commentaires internes d'un ticket (F09, R32, R17, Q24, Q52 §4, Q58, INV-1, INV-2).
 */

beforeEach(fn () => resetTicketNumbers());

/**
 * Commentaires de la fiche, comme le détail les envoie.
 *
 * @return list<array{id: int, author: string|null, body: string, at: string}>
 */
function commentsProp(Ticket $ticket): array
{
    return inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.comments');
}

it('adds a comment, redirects back to the ticket without a flash and shows it to the team (E04-REQ-52)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    $this->travelTo('2026-12-19 08:00:00 UTC');

    storeTicketComment($ticket)->assertRedirect(route('tickets.show', $ticket))->assertSessionMissing('inertia.flash_data.toast');

    $comment = TicketComment::query()->sole();
    expect($comment->ticket_id)->toBe($ticket->id)
        ->and($comment->user_id)->toBe($agent->id)
        ->and($comment->body)->toBe('Client rappelé');

    $this->actingAs($data['users']['supervisor']);
    expect(commentsProp($ticket))->toBe([[
        'id' => $comment->id,
        'author' => 'Hery R.',
        'body' => 'Client rappelé',
        'mentions' => [],
        'at' => '2026-12-19T08:00:00Z',
    ]]);
});

it('lists the comments of this ticket only, oldest first, for every role that sees it (E04-REQ-52)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $logistics = createEditableTicket($data, ['by' => $data['users']['admin'], 'team' => $data['teams']['Logistique']]);
    $this->actingAs($data['users']['agent']);

    $this->travelTo('2026-12-19 08:00:00 UTC');
    storeTicketComment($ticket, ['body' => 'Premier'])->assertRedirect();
    $this->travelTo('2026-12-19 09:00:00 UTC');
    storeTicketComment($ticket, ['body' => 'Deuxième'])->assertRedirect();
    $this->travelTo('2026-12-19 10:00:00 UTC');
    storeTicketComment($ticket, ['body' => 'Troisième'])->assertRedirect();
    $this->actingAs($data['users']['admin']);
    storeTicketComment($logistics, ['body' => 'Autre ticket'])->assertRedirect();

    foreach (['agent', 'observer'] as $role) {
        $this->actingAs($data['users'][$role]);
        $comments = commentsProp($ticket);

        expect(array_column($comments, 'body'))->toBe(['Premier', 'Deuxième', 'Troisième'])
            ->and(array_column($comments, 'at'))->toBe(['2026-12-19T08:00:00Z', '2026-12-19T09:00:00Z', '2026-12-19T10:00:00Z']);
    }
});

it('breaks a tie on the date by the order of recording (E04-REQ-52)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $this->travelTo('2026-12-19 08:00:00 UTC');

    foreach (['a', 'b', 'c'] as $body) {
        storeTicketComment($ticket, ['body' => $body])->assertRedirect();
    }

    expect(array_column(commentsProp($ticket), 'body'))->toBe(['a', 'b', 'c']);
});

it('stores the text trimmed and returns markup verbatim, to be escaped by the client (E04-REQ-52)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => "  ligne 1\nligne 2  "])->assertRedirect();
    storeTicketComment($ticket, ['body' => '<b>x</b>'])->assertRedirect();

    expect(array_column(commentsProp($ticket), 'body'))->toBe(["ligne 1\nligne 2", '<b>x</b>'])
        ->and(TicketComment::query()->orderBy('id')->pluck('body')->all())->toBe(["ligne 1\nligne 2", '<b>x</b>']);
});

it('pushes nothing to the queue and sends nothing to Telegram (E04-REQ-53)', function () {
    Queue::fake();
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket)->assertRedirect();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    expect(Message::query()->count())->toBe(0);
});

it('sends replies in order and never a note or a comment between them (E04-REQ-53)', function () {
    fakeTelegram(['sendMessage' => ['sendMessage.ok', 'sendMessage.ok_556']]);
    $conversation = outboundConversation();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $ticket = TicketFactory::new()->forConversation($conversation)->createdBy($admin)->create();

    storeReply($conversation, ['content' => 'R1'])->assertRedirect();
    storeNote($conversation, ['content' => 'N1 secret'])->assertRedirect();
    storeTicketComment($ticket, ['body' => 'C1 secret'])->assertRedirect();
    storeReply($conversation, ['content' => 'R2'])->assertRedirect();

    $texts = [];
    Http::assertSentCount(2);
    Http::assertSent(function ($request) use (&$texts): bool {
        $texts[] = $request['text'];
        expect((string) $request->body())->not->toContain('secret');

        return true;
    });

    expect($texts)->toBe(['R1', 'R2'])
        ->and(TicketComment::query()->where('body', 'C1 secret')->count())->toBe(1)
        ->and(Message::query()->where('content', 'like', '%C1%')->count())->toBe(0);
});

it('ignores forged direction, send status, ticket, author and date fields (E04-REQ-53)', function () {
    Queue::fake();
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $logistics = createEditableTicket($data, ['by' => $data['users']['admin'], 'team' => $data['teams']['Logistique']]);
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    $this->travelTo('2026-12-19 08:00:00 UTC');

    storeTicketComment($ticket, [
        'body' => 'Forgé',
        'direction' => 'outgoing',
        'send_status' => 'pending',
        'ticket_id' => $logistics->id,
        'user_id' => $data['users']['admin']->id,
        'created_at' => '2020-01-01 00:00:00',
    ])->assertSessionHasNoErrors();

    $comment = TicketComment::query()->sole();
    expect($comment->ticket_id)->toBe($ticket->id)
        ->and($comment->user_id)->toBe($agent->id)
        ->and($comment->created_at->toIso8601ZuluString())->toBe('2026-12-19T08:00:00Z');
    Queue::assertNothingPushed();
});

it('refuses an empty, blank, missing, array or too long comment and writes nothing (E04-REQ-54)', function () {
    Queue::fake();
    Event::fake([TicketCommentAdded::class]);
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $logsBefore = ActivityLog::query()->count();

    foreach ([
        [['body' => ''], 'Saisissez un commentaire.'],
        [['body' => "  \n "], 'Saisissez un commentaire.'],
        [[], 'Saisissez un commentaire.'],
        [['body' => ['a']], 'Saisissez un commentaire.'],
        [['body' => str_repeat('a', 4097)], 'Le commentaire ne doit pas dépasser 4 096 caractères.'],
    ] as [$payload, $error]) {
        storeTicketComment($ticket, $payload)->assertSessionHasErrors(['body' => $error]);
    }

    expect(TicketComment::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe($logsBefore);
    Event::assertNotDispatched(TicketCommentAdded::class);
});

it('refuses a NUL byte or invalid UTF-8 as an input error, not a server error (E04-REQ-54)', function (string $body) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => $body])->assertSessionHasErrors(['body' => 'Saisissez un commentaire.']);

    expect(TicketComment::query()->count())->toBe(0);
})->with([
    'nul byte' => ["Bonjour\0client"],
    'invalid utf-8' => ["Bonjour \xFF\xFE client"],
]);

it('accepts exactly 4 096 characters and stores them intact (E04-REQ-54)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => str_repeat('é', 4096)])->assertSessionHasNoErrors();

    expect(TicketComment::query()->sole()->body)->toBe(str_repeat('é', 4096));
});

it('refuses a comment that carries a file, whatever the field, and writes nothing (E04-REQ-54)', function (array $files) {
    Queue::fake();
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $logsBefore = ActivityLog::query()->count();

    storeTicketComment($ticket, ['body' => 'Commentaire', ...$files])
        ->assertSessionHasErrors(['file' => 'Un commentaire ne peut pas porter de fichier.']);

    expect(TicketComment::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe($logsBefore);
    Queue::assertNothingPushed();
})->with([
    'file' => [fn () => ['file' => uploadedFixture('facture.pdf')]],
    'attachment' => [fn () => ['attachment' => uploadedFixture('facture.pdf')]],
    'files[]' => [fn () => ['files' => [uploadedFixture('facture.pdf')]]],
]);

it('follows the R17 matrix: 302 for who can comment, 403 for the observer (E04-REQ-55)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users'][$role]);

    storeTicketComment($ticket)->assertStatus($status);

    expect(TicketComment::query()->count())->toBe($status === 302 ? 1 : 0);
})->with('ticket comment roles');

it('answers 403 to the observer before looking at the ticket, even an unknown one (E04-REQ-55)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['observer']);

    $this->post('/tickets/999999/commentaires', ['body' => 'x'])->assertForbidden();

    expect(TicketComment::query()->count())->toBe(0);
});

it('answers 404 outside the perimeter and for an unknown or malformed id (E04-REQ-55)', function () {
    $data = ticketPerimeter();
    $logistics = createEditableTicket($data, ['by' => $data['users']['admin'], 'team' => $data['teams']['Logistique']]);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($logistics)->assertNotFound();
    $this->post('/tickets/999999/commentaires', ['body' => 'x'])->assertNotFound();
    $this->post('/tickets/abc/commentaires', ['body' => 'x'])->assertNotFound();

    expect(TicketComment::query()->count())->toBe(0);
});

it('refuses an anonymous visitor', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);

    storeTicketComment($ticket)->assertRedirect(route('login'));

    expect(TicketComment::query()->count())->toBe(0);
});

it('lets the requester and the assignee comment through their own perimeter (E04-REQ-55)', function () {
    $data = ticketPerimeter();
    $direction = $data['teams']['Direction'];
    $requested = TicketFactory::new()->inTeam($direction)->createdBy($data['users']['agent'])->create();
    $assigned = TicketFactory::new()->inTeam($direction)->assignedTo($data['users']['intervenant'])->create();

    $this->actingAs($data['users']['agent']);
    storeTicketComment($requested)->assertRedirect();
    $this->actingAs($data['users']['intervenant']);
    storeTicketComment($assigned)->assertRedirect();

    expect(TicketComment::query()->orderBy('id')->pluck('ticket_id')->all())->toBe([$requested->id, $assigned->id]);
});

it('sends comments to everyone who sees the ticket and the right to comment by role (E04-REQ-55)', function (string $role, int $status) {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users'][$role]);

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect($props['comments'])->toBe([])
        ->and($props['can']['comment'])->toBe($status === 302);
})->with('ticket comment roles');

it('leaves the ticket alone, closed or not: status, dates, team, assignee and updated_at (E04-REQ-56)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data, ['status' => TicketStatus::Pending, 'due_at' => '2026-12-25']);
    $this->actingAs($data['users']['agent']);
    $frozen = '2026-12-10 09:00:00';
    DB::table('tickets')->where('id', $ticket->id)->update(['updated_at' => $frozen]);
    $assignments = DB::table('ticket_assignments')->count();

    $before = (array) DB::table('tickets')->where('id', $ticket->id)->first();
    $this->travelTo('2026-12-19 08:00:00 UTC');
    storeTicketComment($ticket)->assertRedirect();
    expect((array) DB::table('tickets')->where('id', $ticket->id)->first())->toBe($before);

    DB::table('tickets')->where('id', $ticket->id)->update(['status' => 'closed', 'closed_at' => '2026-12-18 10:00:00', 'resolved_at' => '2026-12-17 10:00:00']);
    $closed = (array) DB::table('tickets')->where('id', $ticket->id)->first();
    storeTicketComment($ticket, ['body' => 'Après fermeture'])->assertRedirect();

    expect((array) DB::table('tickets')->where('id', $ticket->id)->first())->toBe($closed)
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Closed)
        ->and(DB::table('ticket_assignments')->count())->toBe($assignments)
        ->and(TicketComment::query()->count())->toBe(2);
});

it('exposes only one POST route for comments, no edit or delete (E04-REQ-56)', function () {
    $uris = [];

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        if (str_contains($route->uri(), 'commentaires')) {
            $uris[] = implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri();
        }
    }

    expect($uris)->toBe(['POST tickets/{ticket}/commentaires']);
});

it('keeps the comment route behind the tickets view and comment permissions (INV-1)', function () {
    $route = app('router')->getRoutes()->getByName('tickets.comments.store');

    expect($route->gatherMiddleware())->toContain('can:tickets.view', 'can:tickets.comment')
        ->and($route->methods())->toBe(['POST']);
});

it('writes ticket.comment_added on the ticket with the comment id only, never the text (E04-REQ-57)', function () {
    Queue::fake();
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    storeTicketComment($ticket, ['body' => 'Texte secret 7731'])->assertRedirect();

    $comment = TicketComment::query()->sole();
    $log = ActivityLog::query()->where('action', 'ticket.comment_added')->sole();
    expect($log->user_id)->toBe($agent->id)
        ->and($log->subject_type)->toBe('ticket')
        ->and($log->subject_id)->toBe($ticket->id)
        ->and($log->details)->toBe(['comment_id' => $comment->id])
        ->and(json_encode(ActivityLog::query()->pluck('details')))->not->toContain('7731');
});

it('rolls back the comment and the event when the history cannot be written (E04-REQ-57)', function () {
    Queue::fake();
    Event::fake([TicketCommentAdded::class]);
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeTicketComment($ticket)->assertStatus(500);

    expect(TicketComment::query()->count())->toBe(0);
    Event::assertNotDispatched(TicketCommentAdded::class);
});

it('publishes TicketCommentAdded once with ids only, and never on a refusal (E04-REQ-57)', function () {
    Event::fake([TicketCommentAdded::class]);
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => ''])->assertSessionHasErrors('body');
    Event::assertNotDispatched(TicketCommentAdded::class);

    storeTicketComment($ticket)->assertRedirect();

    $comment = TicketComment::query()->sole();
    Event::assertDispatchedTimes(TicketCommentAdded::class, 1);
    Event::assertDispatched(TicketCommentAdded::class, fn (TicketCommentAdded $event): bool => $event->ticketId === $ticket->id && $event->commentId === $comment->id);
});

it('never logs the comment text (E04-REQ-57)', function () {
    Queue::fake();
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn ($event) => $logs->append($event));
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => 'Secret 4417'])->assertRedirect();

    $logged = collect($logs)->map(fn ($log): string => $log->message.json_encode($log->context))->implode("\n");
    expect($logged)->not->toContain('4417');
});

it('keeps exactly the comment columns and a length guard in the database', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);

    expect(Schema::getColumnListing('ticket_comments'))->toBe(['id', 'ticket_id', 'user_id', 'body', 'created_at', 'updated_at'])
        ->and(fn () => DB::table('ticket_comments')->insert(['ticket_id' => $ticket->id, 'user_id' => $data['users']['agent']->id, 'body' => '', 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(QueryException::class);
});

it('lets a team add, read and follow comments end to end without any Telegram call (story 4.5)', function () {
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $conversation = outboundConversation();
    $admin = User::factory()->admin()->create();
    $ticket = TicketFactory::new()->forConversation($conversation)->createdBy($admin)->create();
    $this->actingAs($admin);

    storeTicketComment($ticket, ['body' => 'Rappeler le client'])->assertRedirect(route('tickets.show', $ticket));
    $this->travelTo(now()->addMinute());
    storeTicketComment($ticket, ['body' => "Client rappelé\nOK"])->assertRedirect();

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');
    expect(array_column($props['comments'], 'body'))->toBe(['Rappeler le client', "Client rappelé\nOK"])
        ->and($props['history'][0]['sentence'])->toBe('a ajouté un commentaire')
        ->and($props['can']['comment'])->toBeTrue();
    Http::assertNothingSent();
    expect(Message::query()->count())->toBe(0);
});
