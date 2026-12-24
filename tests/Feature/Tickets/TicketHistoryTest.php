<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\TicketHistory;
use App\Http\Presenters\Tickets\TicketHistoryPresenter;
use Database\Factories\CustomerFactory;
use Database\Factories\TicketFactory;

beforeEach(fn () => resetTicketNumbers());

/**
 * Phrases de l'historique du détail, de la plus récente à la plus ancienne.
 *
 * @return list<string>
 */
function historySentences(Ticket $ticket): array
{
    return array_column(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.history'), 'sentence');
}

it('shows the four history entries of a ticket created from messages, newest first (E04-REQ-51)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $agent = $data['users']['agent'];
    $this->actingAs($agent);
    $this->travelTo('2026-12-19 08:00:00 UTC');

    storeConversationTicket($data, $g, ['message_ids' => [$m['m1']->id]])->assertRedirect();
    $ticket = Ticket::query()->sole();
    attachTicketMessages($g, $ticket, [$m['m2']->id, $m['m3']->id])->assertRedirect();
    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])->assertRedirect();

    foreach (['agent', 'observer'] as $role) {
        $this->actingAs($data['users'][$role]);
        $history = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.history');

        expect(array_column($history, 'sentence'))->toBe([
            'a changé le statut de Nouveau à Ouvert',
            'a ajouté 2 messages',
            'a affecté le ticket à Support',
            'a créé le ticket',
        ])
            ->and(array_unique(array_column($history, 'author')))->toBe(['Hery R.'])
            ->and($history[0]['at'])->toBe('2026-12-19T08:00:00Z')
            ->and(array_keys($history[0]))->toBe(['id', 'author', 'sentence', 'at']);
    }
});

it('says what each change did, in French (E04-REQ-51)', function () {
    $data = ticketPerimeter();
    $customer = CustomerFactory::new()->create();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);
    $edit = fn (array $changes) => $this->put(route('tickets.update', $ticket), editPayload($changes))->assertRedirect();

    $edit(['priority' => 'high']);
    expect(historySentences($ticket)[0])->toBe('a changé la priorité de Normale à Haute');

    $edit(['priority' => 'high', 'due_at' => '2027-01-05']);
    expect(historySentences($ticket)[0])->toBe("a changé l'échéance");

    $edit(['priority' => 'high', 'due_at' => '2027-01-05', 'title' => 'Autre', 'description' => 'Texte', 'customer_id' => $customer->id]);
    expect(historySentences($ticket)[0])->toBe('a modifié le titre, la description et le client');

    $edit(['priority' => 'low', 'due_at' => '2027-01-05', 'title' => 'Encore', 'description' => 'Texte', 'customer_id' => $customer->id]);
    expect(historySentences($ticket)[0])->toBe('a modifié le titre et la priorité');
});

it('says "1 message" in the singular and names the team and the agent of an assignment (E04-REQ-51)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $g, ['message_ids' => [$m['m1']->id], 'assigned_user_id' => $data['users']['agent']->id])->assertRedirect();
    $ticket = Ticket::query()->sole();
    attachTicketMessages($g, $ticket, [$m['m2']->id])->assertRedirect();

    expect(historySentences($ticket))->toBe([
        'a ajouté 1 message',
        'a affecté le ticket à Support · Hery R.',
        'a créé le ticket',
    ]);
});

it('keeps only the history of this ticket, never another subject with the same id, and the 200 newest rows (E04-REQ-51)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $logger = app(ActivityLogger::class);
    $agent = $data['users']['agent'];
    $other = createEditableTicket($data, ['title' => 'Autre ticket']);
    $conversationLog = ActivityLog::query()->forceCreate([
        'user_id' => $agent->id,
        'action' => 'conversation.closed',
        'subject_type' => 'conversation',
        'subject_id' => $ticket->id,
        'details' => null,
    ]);
    $logger->record($agent, ActivityAction::TicketUpdated, $other, ['fields' => ['title']]);

    for ($i = 0; $i < 205; $i++) {
        $logger->record($agent, ActivityAction::TicketUpdated, $ticket, ['fields' => ['title']]);
    }

    $logs = app(TicketHistory::class)->handle($ticket);

    expect($logs)->toHaveCount(200)
        ->and($logs->pluck('subject_id')->unique()->all())->toBe([$ticket->id])
        ->and($logs->pluck('subject_type')->unique()->all())->toBe(['ticket'])
        ->and($logs->pluck('id')->contains($conversationLog->id))->toBeFalse()
        ->and($logs->first()->id)->toBeGreaterThan($logs->last()->id);
});

it('skips actions the section cannot say and names a missing author as null', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $logger = app(ActivityLogger::class);
    $logger->record(null, ActivityAction::NoteAdded, $ticket);

    $entries = app(TicketHistoryPresenter::class)->present(app(TicketHistory::class)->handle($ticket));

    expect(array_column($entries, 'sentence'))->toBe(['a affecté le ticket à Support', 'a créé le ticket']);

    $logger->record(null, ActivityAction::TicketStatusChanged, $ticket, ['from' => 'new', 'to' => 'closed']);
    $first = app(TicketHistoryPresenter::class)->present(app(TicketHistory::class)->handle($ticket))[0];

    expect($first['author'])->toBeNull()
        ->and($first['sentence'])->toBe('a changé le statut de Nouveau à Fermé');
});

it('shows an empty history as an empty list', function () {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->create();
    $this->actingAs($data['users']['agent']);

    expect(inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.history'))->toBe([]);
});

it('says "a ajouté un commentaire" for a comment, without its text (E04-REQ-57)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data);
    $this->actingAs($data['users']['agent']);

    storeTicketComment($ticket, ['body' => 'Texte confidentiel'])->assertRedirect();

    $entries = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.history');

    expect($entries[0]['sentence'])->toBe('a ajouté un commentaire')
        ->and($entries[0]['author'])->toBe('Hery R.')
        ->and(json_encode($entries))->not->toContain('confidentiel');
});

it('says « réaffecté » when the ticket had an assignee, « affecté » otherwise (E05-REQ-11, Q71)', function (string $key, bool $assignee, string $sentence) {
    $data = assignmentTickets();
    $ticket = $data['tickets'][$key];
    $target = $key === 'T' ? $data['users']['fanja'] : $data['users']['agent'];
    $this->actingAs($data['users']['lina']);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $assignee ? $target->id : null])
        ->assertSessionHasNoErrors();

    expect(historySentences($ticket)[0])->toBe($sentence);
})->with([
    'another assignee' => ['T', true, 'a réaffecté le ticket de Support · Hery R. à Support · Fanja'],
    'assignee removed' => ['T', false, 'a réaffecté le ticket de Support · Hery R. à Support'],
    'first assignee' => ['F', true, 'a affecté le ticket à Support · Hery R.'],
]);
