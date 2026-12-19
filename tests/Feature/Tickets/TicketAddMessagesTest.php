<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Actions\AddMessagesToTicket;
use App\Domain\Tickets\Events\TicketMessagesAdded;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => resetTicketNumbers());

/**
 * Ticket T1 de G créé depuis m1 et m2 par l'agent, puis vieilli pour que
 * `updated_at` prouve qu'un ajout ne l'enregistre pas.
 *
 * @param  array<string, mixed>  $data
 */
function ticketOfG(array $data): Ticket
{
    test()->actingAs($data['users']['agent']);
    storeConversationTicket($data, $data['conversations']['G'])->assertRedirect();
    $ticket = Ticket::query()->sole();
    DB::table('tickets')->where('id', $ticket->id)->update(['updated_at' => '2026-12-10 10:00:00']);

    return $ticket->refresh();
}

it('adds a reminder to the ticket without touching its status, due date, assignment or updated_at (E04-REQ-33)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $before = ticketOfG($data);
    $assignments = TicketAssignment::query()->count();

    attachTicketMessages($g, $before, [$m['m3']->id])
        ->assertRedirect(route('conversations.show', $g))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '1 message ajouté à SAV-000001.']);

    $after = Ticket::query()->findOrFail($before->id);
    expect(DB::table('ticket_messages')->where('ticket_id', $before->id)->count())->toBe(3)
        ->and($after->only(['status', 'priority', 'due_at', 'team_id', 'assigned_user_id', 'updated_at']))
        ->toEqual($before->only(['status', 'priority', 'due_at', 'team_id', 'assigned_user_id', 'updated_at']))
        ->and(TicketAssignment::query()->count())->toBe($assignments);
});

it('counts the messages really added in the confirmation (Q56 §5)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $ticket = ticketOfG($data);

    attachTicketMessages($data['conversations']['G'], $ticket, [$m['m3']->id, $m['m4']->id, $m['r1']->id])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '3 messages ajoutés à SAV-000001.']);
});

it('refuses messages already linked, then adds only the new ones (E04-REQ-35)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $ticket = ticketOfG($data);
    Event::fake([TicketMessagesAdded::class]);
    $logs = ActivityLog::query()->count();

    attachTicketMessages($g, $ticket, [$m['m1']->id, $m['m2']->id])
        ->assertSessionHasErrors(['message_ids' => 'Ces messages sont déjà liés à ce ticket.']);

    expect(ActivityLog::query()->count())->toBe($logs);
    Event::assertNotDispatched(TicketMessagesAdded::class);

    attachTicketMessages($g, $ticket, [$m['m2']->id, $m['m4']->id])
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => '1 message ajouté à SAV-000001.']);

    expect(ActivityLog::query()->where('action', 'ticket.messages_added')->sole()->details)->toBe(['message_ids' => [$m['m4']->id]]);
});

it('refuses a note, another conversation, an unknown or a duplicated message (E04-REQ-28, E04-REQ-32)', function (string $case) {
    $data = ticketConversation();
    $m = $data['messages'];
    $ticket = ticketOfG($data);
    $logs = ActivityLog::query()->count();

    $ids = match ($case) {
        'note' => [$m['n1']->id],
        'other conversation' => [$m['m3']->id, $m['o1']->id],
        'unknown' => [$m['m3']->id, 999999],
        'duplicate' => [$m['m3']->id, $m['m3']->id],
    };

    attachTicketMessages($data['conversations']['G'], $ticket, $ids)
        ->assertSessionHasErrors(['message_ids' => 'Ces messages ne peuvent pas être liés à un ticket.']);

    expect(DB::table('ticket_messages')->where('ticket_id', $ticket->id)->count())->toBe(2)
        ->and(ActivityLog::query()->count())->toBe($logs);
})->with(['note', 'other conversation', 'unknown', 'duplicate']);

it('refuses an empty selection and more than 50 messages (E04-REQ-38)', function () {
    $data = ticketConversation();
    $ticket = ticketOfG($data);
    $g = $data['conversations']['G'];

    attachTicketMessages($g, $ticket, [])->assertSessionHasErrors(['message_ids' => 'Choisissez au moins un message.']);
    $this->post(route('conversations.tickets.messages.store', [$g, $ticket]), [])->assertSessionHasErrors(['message_ids' => 'Choisissez au moins un message.']);
    attachTicketMessages($g, $ticket, range(1, 51))->assertSessionHasErrors(['message_ids' => 'Choisissez 50 messages au plus.']);
});

it('answers 404 for a ticket of another conversation, without conversation, or unknown (E04-REQ-34)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['admin']);
    $ofO = TicketFactory::new()->inTeam($data['teams']['Support'])->forConversation($data['conversations']['O'])->create();
    $none = TicketFactory::new()->inTeam($data['teams']['Support'])->create();

    attachTicketMessages($g, $ofO, [$m['m1']->id])->assertNotFound();
    attachTicketMessages($g, $none, [$m['m1']->id])->assertNotFound();
    $this->post("/conversations/{$g->id}/tickets/999999/messages", ['message_ids' => [$m['m1']->id]])->assertNotFound();

    expect(DB::table('ticket_messages')->count())->toBe(0);
});

it('allows add for admin, supervisor and agent only (E04-REQ-37)', function (string $role, int $status) {
    $data = ticketConversation();
    $ticket = ticketOfG($data);
    $this->actingAs($data['users'][$role]);

    attachTicketMessages($data['conversations']['G'], $ticket, [$data['messages']['m3']->id])->assertStatus($status);

    expect(DB::table('ticket_messages')->where('ticket_id', $ticket->id)->count())->toBe($status === 302 ? 3 : 2);
})->with('ticket attach roles');

it('answers 404 to an agent for a ticket outside their perimeter (E04-REQ-37)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['admin']);
    $direction = TicketFactory::new()->inTeam($data['teams']['Direction'])->createdBy($data['users']['admin'])->forConversation($g)->create();
    $this->actingAs($data['users']['agent']);

    attachTicketMessages($g, $direction, [$data['messages']['m3']->id])->assertNotFound();

    expect(DB::table('ticket_messages')->count())->toBe(0);
});

it('answers 404 when the conversation is outside the perimeter even for a visible ticket id', function () {
    $data = ticketConversation();
    $ticket = ticketOfG($data);

    attachTicketMessages($data['conversations']['L'], $ticket, [$data['messages']['l1']->id])->assertNotFound();
});

it('writes ticket.messages_added with the added ids and dispatches TicketMessagesAdded once (E04-REQ-42)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $ticket = ticketOfG($data);
    Event::fake([TicketMessagesAdded::class]);

    attachTicketMessages($data['conversations']['G'], $ticket, [$m['m4']->id, $m['m3']->id])->assertRedirect();

    $row = ActivityLog::query()->where('action', 'ticket.messages_added')->sole();
    expect($row->subject_type)->toBe('ticket')
        ->and($row->subject_id)->toBe($ticket->id)
        ->and($row->user_id)->toBe($data['users']['agent']->id)
        ->and($row->details)->toBe(['message_ids' => [$m['m3']->id, $m['m4']->id]])
        ->and(json_encode($row->details, JSON_THROW_ON_ERROR))->not->toContain('relance');

    Event::assertDispatchedTimes(TicketMessagesAdded::class, 1);
    Event::assertDispatched(TicketMessagesAdded::class, fn (TicketMessagesAdded $event): bool => $event->ticketId === $ticket->id && $event->messageIds === [$m['m3']->id, $m['m4']->id]);
});

it('rolls back the links and sends no event when the history cannot be written (E04-REQ-42)', function () {
    $data = ticketConversation();
    $ticket = ticketOfG($data);
    Event::fake([TicketMessagesAdded::class]);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('history down'));

    attachTicketMessages($data['conversations']['G'], $ticket, [$data['messages']['m3']->id])->assertStatus(500);

    expect(DB::table('ticket_messages')->where('ticket_id', $ticket->id)->count())->toBe(2);
    Event::assertNotDispatched(TicketMessagesAdded::class);
});

it('links one message to two tickets, shown in number order (E04-REQ-36)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $first = ticketOfG($data);
    storeConversationTicket($data, $g, ['title' => 'Deuxième ticket', 'message_ids' => [$m['m2']->id]])->assertRedirect();
    $second = Ticket::query()->where('title', 'Deuxième ticket')->sole();

    $messages = collect(inertiaGet(route('conversations.show', $g))->json('props.thread.messages'))->keyBy('id');

    expect(DB::table('ticket_messages')->where('message_id', $m['m2']->id)->count())->toBe(2)
        ->and(array_column($messages[$m['m2']->id]['tickets'], 'id'))->toBe([$first->id, $second->id])
        ->and(array_column($messages[$m['m1']->id]['tickets'], 'id'))->toBe([$first->id]);
});

it('orders the badges by the numeric part of the number even when the prefix differs (Q56 §6)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $support = $data['teams']['Support'];
    $this->actingAs($data['users']['admin']);
    $ten = TicketFactory::new()->inTeam($support)->forConversation($g)->create(['ticket_number' => 'AAA-000010']);
    $nine = TicketFactory::new()->inTeam($support)->forConversation($g)->create(['ticket_number' => 'ZZZ-000009']);
    DB::table('ticket_messages')->insert([
        ['ticket_id' => $ten->id, 'message_id' => $m['m1']->id],
        ['ticket_id' => $nine->id, 'message_id' => $m['m1']->id],
    ]);

    $messages = collect(inertiaGet(route('conversations.show', $g))->json('props.thread.messages'))->keyBy('id');

    expect(array_column($messages[$m['m1']->id]['tickets'], 'number'))->toBe(['ZZZ-000009', 'AAA-000010']);
});

it('shows each user only the tickets of their perimeter in the badges (E04-REQ-39)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $t1 = ticketOfG($data);
    $this->actingAs($data['users']['admin']);
    $t3 = TicketFactory::new()->inTeam($data['teams']['Direction'])->createdBy($data['users']['admin'])->forConversation($g)->createdAt(Carbon::now()->addDay())->create();
    DB::table('ticket_messages')->insert(['ticket_id' => $t3->id, 'message_id' => $m['m1']->id]);

    $thread = fn () => collect(inertiaGet(route('conversations.show', $g))->json('props.thread.messages'))->keyBy('id');

    $this->actingAs($data['users']['agent']);
    expect(array_column($thread()[$m['m1']->id]['tickets'], 'id'))->toBe([$t1->id]);

    $this->actingAs($data['users']['admin']);
    expect(array_column($thread()[$m['m1']->id]['tickets'], 'id'))->toBe([$t1->id, $t3->id]);

    // L'observateur voit les pastilles de son périmètre, sans pouvoir sélectionner.
    $this->actingAs($data['users']['observer']);
    expect(array_column($thread()[$m['m1']->id]['tickets'], 'id'))->toBe([$t1->id]);
});

it('refuses with the shared wording a ticket of another conversation reaching the action directly (R31)', function () {
    $data = ticketConversation();
    $ticketOfG = ticketOfG($data);

    expect(fn () => app(AddMessagesToTicket::class)->handle($data['users']['agent'], $data['conversations']['O'], $ticketOfG, [$data['messages']['o1']->id]))
        ->toThrow(ValidationException::class, 'Ces messages ne peuvent pas être liés à un ticket.');
    expect(DB::table('ticket_messages')->where('ticket_id', $ticketOfG->id)->count())->toBe(2);
});
