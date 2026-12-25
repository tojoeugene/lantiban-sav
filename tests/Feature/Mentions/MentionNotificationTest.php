<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Mentions\Events\ColleaguesMentioned;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Messages\Models\Message;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Realtime\Events\ConversationUpdate;
use App\Domain\Realtime\Events\NotificationSignal;
use App\Domain\Realtime\Events\TicketUpdate;
use App\Domain\Tickets\Models\TicketComment;
use App\Jobs\Notifications\CreateUserNotification;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Notification d'un collègue mentionné (E05-REQ-28, Q74) : une par texte, des
 * identifiants seulement, accès revérifié dans le job et à l'affichage.
 */

beforeEach(function () {
    resetTicketNumbers();
    $this->data = assignmentTickets();
    $this->fanja = $this->data['users']['fanja'];
    $this->conversation = $this->data['conversations']['S-open'];
    $this->ticket = $this->data['tickets']['T'];
    $this->actingAs($this->data['users']['agent']);
});

/** Ajoute une note qui mentionne Fanja. */
function noteForFanja(string $text = 'Vois avec @Fanja'): void
{
    storeNote(test()->conversation, ['content' => $text, 'mentions' => [mentionEntry(test()->fanja, $text)]])
        ->assertRedirect()->assertSessionHasNoErrors();
}

/** Ajoute un commentaire qui mentionne Fanja. */
function commentForFanja(string $text = 'Vois avec @Fanja'): void
{
    storeTicketComment(test()->ticket, ['body' => $text, 'mentions' => [mentionEntry(test()->fanja, $text)]])
        ->assertRedirect()->assertSessionHasNoErrors();
}

/**
 * @return list<array<string, mixed>> lignes de la page des notifications, la plus ancienne d'abord
 */
function mentionRows(): array
{
    return array_reverse(inertiaGet(route('notifications.index'))->assertOk()->json('props.notifications.data'));
}

it('notifies the mentioned colleague with the element and the author only (E05-REQ-28)', function () {
    noteForFanja();
    commentForFanja();
    $author = $this->data['users']['agent'];

    expect(notificationTypes($this->fanja))->toBe(['conversation.mentioned', 'ticket.mentioned'])
        ->and(Notification::query()->orderBy('id')->pluck('data')->all())->toEqual([
            ['conversation_id' => $this->conversation->id, 'by_user_id' => $author->id],
            ['ticket_id' => $this->ticket->id, 'by_user_id' => $author->id],
        ])
        ->and(Notification::query()->count())->toBe(2);
});

it('makes one notification for two mentions in a text, and two for two texts (E05-REQ-28)', function () {
    $text = '@Fanja et encore @Fanja';
    $first = mentionEntry($this->fanja, $text);

    storeNote($this->conversation, ['content' => $text, 'mentions' => [$first, [...$first, 'offset' => 17]]])->assertSessionHasNoErrors();

    expect(Mention::query()->count())->toBe(2)
        ->and(notificationTypes($this->fanja))->toBe(['conversation.mentioned']);

    noteForFanja();

    expect(notificationTypes($this->fanja))->toBe(['conversation.mentioned', 'conversation.mentioned']);
});

it('says the sentence, opens the element and marks the row read (E05-REQ-28)', function () {
    noteForFanja();
    commentForFanja();
    $this->actingAs($this->fanja);
    [$note, $comment] = mentionRows();

    expect($note['text'])->toBe('Hery R. vous mentionne dans une note de la conversation '.$this->conversation->load('chat.participant')->displayName())
        ->and($comment['text'])->toBe("Hery R. vous mentionne dans un commentaire du ticket {$this->ticket->ticket_number}")
        ->and($comment['detail'])->toBe($this->ticket->title)
        ->and([$note['canOpen'], $comment['canOpen']])->toBe([true, true]);

    $this->post(route('notifications.open', $note['id']))->assertRedirect(route('conversations.show', $this->conversation));
    $this->post(route('notifications.open', $comment['id']))->assertRedirect(route('tickets.show', $this->ticket));

    expect(Notification::query()->whereNull('read_at')->count())->toBe(0);
});

it('writes no notification for a colleague who loses access before the job (E05-REQ-28)', function () {
    Bus::fake([CreateUserNotification::class]);

    noteForFanja();
    commentForFanja();
    $this->data['teams']['Support']->members()->detach($this->fanja->id);

    foreach (Bus::dispatched(CreateUserNotification::class) as $job) {
        app()->call([$job, 'handle']);
    }

    expect(Notification::query()->count())->toBe(0);
});

it('shows the generic text, with no name or number, once access is lost (E05-REQ-28)', function () {
    noteForFanja();
    commentForFanja();
    $this->data['teams']['Support']->members()->detach($this->fanja->id);
    $this->actingAs($this->fanja);

    $rows = mentionRows();

    expect(array_column($rows, 'text'))->toBe(["Cet élément n'est plus accessible.", "Cet élément n'est plus accessible."])
        ->and(array_column($rows, 'detail'))->toBe([null, null])
        ->and(array_column($rows, 'canOpen'))->toBe([false, false])
        ->and(json_encode($rows))->not->toContain($this->ticket->ticket_number, 'Hery');
});

it('tells an assignee of the mention only (E05-REQ-28)', function () {
    $hery = $this->data['users']['agent'];
    $this->actingAs($this->fanja);

    storeTicketComment($this->ticket, ['body' => '@Hery R.', 'mentions' => [mentionEntry($hery, '@Hery R.')]])->assertSessionHasNoErrors();

    expect(notificationTypes($hery))->toBe(['ticket.mentioned']);
});

it('keeps the text and its mentions when the queue refuses the job, logging ids only (E05-REQ-28)', function () {
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('redis://secret'));
    $logged = captureLogs();

    noteForFanja('Secret4417 @Fanja');

    $warnings = array_values(array_filter($logged->getArrayCopy(), fn (MessageLogged $log): bool => $log->message === 'Notification creation failed'));

    expect(Message::query()->count())->toBe(1)
        ->and(Mention::query()->count())->toBe(1)
        ->and($warnings)->toHaveCount(1)
        ->and(array_keys($warnings[0]->context))->toBe(['type', 'event_id', 'user_id', 'conversation_id'])
        ->and(json_encode($warnings[0]->context))->not->toContain('secret', 'Secret4417', 'Fanja');
});

it('carries no text and no name in the event, data, job, broadcasts, history or logs (INV-4)', function () {
    $zed = $this->fanja;
    $zed->forceFill(['name' => 'Nomzarasecret'])->save();
    $events = [];
    Event::listen(ColleaguesMentioned::class, function (ColleaguesMentioned $event) use (&$events): void {
        $events[] = get_object_vars($event);
    });
    Event::fake([ConversationUpdate::class, TicketUpdate::class, NotificationSignal::class]);
    $logged = captureLogs();
    // Vraie file : la charge enregistrée est lue avant le worker.
    config(['queue.default' => 'database']);

    noteForFanja('Textezarasecret @Nomzarasecret');
    commentForFanja('Textezarasecret @Nomzarasecret');

    $payloads = DB::table('jobs')->where('queue', 'default')->pluck('payload')->implode('');
    runQueueWorkerOnce('default');
    runQueueWorkerOnce('default');

    $broadcasts = [];
    foreach ([ConversationUpdate::class, TicketUpdate::class, NotificationSignal::class] as $class) {
        foreach (Event::dispatched($class) as [$event]) {
            $broadcasts[] = $event->broadcastWith();
        }
    }

    $this->actingAs($zed);
    $sinks = [
        'event' => json_encode($events),
        'data' => json_encode(Notification::query()->pluck('data')->all()),
        'payload' => $payloads,
        'broadcast' => json_encode($broadcasts),
        'history' => json_encode(ActivityLog::query()->pluck('details')->all()),
        'logs' => json_encode(array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $logged->getArrayCopy())),
    ];

    expect(Notification::query()->count())->toBe(2)
        ->and($events)->toHaveCount(2)
        ->and($payloads)->toContain('CreateUserNotification')
        ->and($broadcasts)->not->toBe([]);

    foreach ($sinks as $name => $sink) {
        expect($sink)->not->toContain('zarasecret', $name);
    }

    expect(json_encode(mentionRows()))->not->toContain('Textezarasecret');
});

it('runs the story: a note reaches Fanja and nothing goes to Telegram, an intervenant only in a comment, a NUL byte is refused (Verify)', function () {
    $ivan = $this->data['users']['intervenant'];

    noteForFanja();

    $this->actingAs($this->fanja);
    [$row] = mentionRows();
    $this->post(route('notifications.open', $row['id']))->assertRedirect(route('conversations.show', $this->conversation));

    $this->actingAs($this->data['users']['agent']);
    expect(mentionableNames($this->conversation))->not->toContain('Ivan Intervenant')
        ->and(mentionableNames($this->ticket))->toContain('Ivan Intervenant');

    $text = '@Ivan Intervenant';
    storeNote($this->conversation, ['content' => $text, 'mentions' => [mentionEntry($ivan, $text)]])->assertSessionHasErrors('mentions');
    session()->forget('errors');
    storeTicketComment($this->ticket, ['body' => $text, 'mentions' => [mentionEntry($ivan, $text)]])->assertSessionHasNoErrors();
    storeNote($this->conversation, ['content' => "a\0b"])->assertStatus(302)->assertSessionHasErrors(['content' => 'Saisissez une note.']);

    expect(notificationTypes($ivan))->toBe(['ticket.mentioned'])
        ->and(Message::query()->count())->toBe(1)
        ->and(TicketComment::query()->count())->toBe(1);
    Http::assertNothingSent();
});
