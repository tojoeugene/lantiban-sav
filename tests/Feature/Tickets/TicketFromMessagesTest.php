<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => resetTicketNumbers());

it('creates a ticket from the selected messages and returns to the conversation (E04-REQ-29)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $g)
        ->assertRedirect(route('conversations.show', $g))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ticket SAV-000001 créé.']);

    $ticket = Ticket::query()->sole();
    expect($ticket->conversation_id)->toBe($g->id)
        ->and($ticket->team_id)->toBe($data['teams']['Support']->id)
        ->and($ticket->created_by)->toBe($data['users']['agent']->id)
        ->and(DB::table('ticket_messages')->where('ticket_id', $ticket->id)->orderBy('message_id')->pluck('message_id')->all())
        ->toBe([$data['messages']['m1']->id, $data['messages']['m2']->id])
        ->and(TicketAssignment::query()->where('ticket_id', $ticket->id)->count())->toBe(1);
});

it('links replies as well as incoming messages (Q51 §6)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $data['conversations']['G'], ['message_ids' => [$data['messages']['r1']->id]])->assertRedirect();

    expect(DB::table('ticket_messages')->pluck('message_id')->all())->toBe([$data['messages']['r1']->id]);
});

it('refuses a note, another conversation, an unknown or a duplicated message without writing anything (E04-REQ-28, E04-REQ-32)', function (string $case) {
    $data = ticketConversation();
    $m = $data['messages'];
    $this->actingAs($data['users']['agent']);

    $ids = match ($case) {
        'note with others' => [$m['m1']->id, $m['n1']->id],
        'note alone' => [$m['n1']->id],
        'other conversation' => [$m['m1']->id, $m['o1']->id],
        'unknown' => [$m['m1']->id, 999999],
        'duplicate' => [$m['m1']->id, $m['m1']->id],
        'not a list of integers' => [$m['m1']->id, 'abc'],
    };

    storeConversationTicket($data, $data['conversations']['G'], ['message_ids' => $ids])
        ->assertSessionHasErrors(['message_ids' => 'Ces messages ne peuvent pas être liés à un ticket.']);

    expect(Ticket::query()->count())->toBe(0)
        ->and(DB::table('ticket_messages')->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);

    // Le numéro n'a pas été consommé (Q55 §1).
    storeConversationTicket($data, $data['conversations']['G'])->assertRedirect();
    expect(Ticket::query()->sole()->ticket_number)->toBe('SAV-000001');
})->with(['note with others', 'note alone', 'other conversation', 'unknown', 'duplicate', 'not a list of integers']);

it('refuses an empty selection and more than 50 messages (E04-REQ-38)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $g, ['message_ids' => []])->assertSessionHasErrors(['message_ids' => 'Choisissez au moins un message.']);
    $payload = [
        'title' => 'Sans messages',
        'team_id' => $data['teams']['Support']->id,
    ];
    $this->post(route('conversations.tickets.store', $g), $payload)->assertSessionHasErrors(['message_ids' => 'Choisissez au moins un message.']);
    storeConversationTicket($data, $g, ['message_ids' => range(1, 51)])->assertSessionHasErrors(['message_ids' => 'Choisissez 50 messages au plus.']);

    expect(Ticket::query()->count())->toBe(0);
});

it('applies the ticket field rules of the story 4.2 form on the selection route too', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $data['conversations']['G'], ['title' => '', 'team_id' => null])
        ->assertSessionHasErrors(['title' => 'Saisissez un titre.', 'team_id' => 'Choisissez une équipe.']);

    expect(Ticket::query()->count())->toBe(0);
});

it('allows create for admin, supervisor and agent only, in the perimeter of the conversation (E04-REQ-31)', function (string $role, int $status) {
    $data = ticketConversation();
    $this->actingAs($data['users'][$role]);

    storeConversationTicket($data, $data['conversations']['G'])->assertStatus($status);

    expect(Ticket::query()->count())->toBe($status === 302 ? 1 : 0);
})->with('ticket create roles');

it('answers 404 to an agent outside the conversation perimeter and consumes no number (E04-REQ-31)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $data['conversations']['L'], ['message_ids' => [$data['messages']['l1']->id]])->assertNotFound();
    $this->post(route('conversations.tickets.store', 999999), ['title' => 'x', 'team_id' => 1, 'message_ids' => [1]])->assertNotFound();

    expect(Ticket::query()->count())->toBe(0);
    storeConversationTicket($data, $data['conversations']['G'])->assertRedirect();
    expect(Ticket::query()->sole()->ticket_number)->toBe('SAV-000001');
});

it('lets the administrator create from a conversation of any team', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['admin']);

    storeConversationTicket($data, $data['conversations']['L'], ['message_ids' => [$data['messages']['l1']->id]])->assertRedirect();

    expect(Ticket::query()->sole()->conversation_id)->toBe($data['conversations']['L']->id);
});

it('keeps a ticket created from messages assigned through the assignment service only (INV-7)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $data['conversations']['G'], ['assigned_user_id' => $data['users']['agent']->id])->assertRedirect();

    $ticket = Ticket::query()->sole();
    $assignment = TicketAssignment::query()->sole();
    expect($ticket->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and($assignment->user_id)->toBe($data['users']['agent']->id)
        ->and($assignment->assigned_by)->toBe($data['users']['agent']->id);

    storeConversationTicket($data, $data['conversations']['G'], ['assigned_user_id' => $data['users']['mamy']->id])
        ->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);
    expect(Ticket::query()->count())->toBe(1);
});

it('writes ticket.created with the linked message ids then ticket.assigned, and dispatches TicketCreated once (E04-REQ-42)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);
    Event::fake([TicketCreated::class]);

    // Ordre de saisie inversé : l'historique liste les identifiants croissants.
    storeConversationTicket($data, $data['conversations']['G'], ['message_ids' => [$data['messages']['m2']->id, $data['messages']['m1']->id]])->assertRedirect();

    $rows = ActivityLog::query()->orderBy('id')->get();
    expect($rows->pluck('action')->all())->toBe(['ticket.created', 'ticket.assigned'])
        ->and($rows[0]->details)->toBe(['message_ids' => [$data['messages']['m1']->id, $data['messages']['m2']->id]])
        ->and(json_encode($rows->all(), JSON_THROW_ON_ERROR))->not->toContain('compte pub');

    Event::assertDispatchedTimes(TicketCreated::class, 1);
});

it('rolls back the ticket, its links and its number-bearing rows when the history cannot be written (E04-REQ-42)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    storeConversationTicket($data, $data['conversations']['G'])->assertStatus(500);

    expect(Ticket::query()->count())->toBe(0)
        ->and(DB::table('ticket_messages')->count())->toBe(0)
        ->and(TicketAssignment::query()->count())->toBe(0);
});

it('offers the team options and the author customers on the conversation page (E04-REQ-30)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];

    $this->actingAs($data['users']['agent']);
    $props = inertiaGet(route('conversations.show', $g))->assertOk()->json('props');
    $listProps = inertiaGet(route('tickets.index'))->assertOk()->json('props');
    $byId = collect($props['thread']['messages'])->keyBy('id');

    expect($props['teamOptions'])->toBe($listProps['teamOptions'])
        ->and($props['teamOptions'])->not->toBeEmpty()
        ->and($byId[$m['m1']->id]['senderCustomers'])->toBe([['id' => $data['customers']['boutique']->id, 'name' => 'Boutique Analakely']])
        ->and($byId[$m['m4']->id]['senderCustomers'])->toBe([])
        ->and($byId[$m['r1']->id]['senderCustomers'])->toBe([])
        ->and($props['conversation']['can']['createTicket'])->toBeTrue()
        ->and($props['conversation']['can']['attachMessages'])->toBeTrue();

    $this->actingAs($data['users']['observer']);
    $observer = inertiaGet(route('conversations.show', $g))->assertOk()->json('props');
    expect($observer['teamOptions'])->toBe([])
        ->and($observer['conversation']['can']['createTicket'])->toBeFalse()
        ->and($observer['conversation']['can']['attachMessages'])->toBeFalse();
});

it('creates the ticket of the story scenario, adds a reminder and shows both on the detail (verify scenario)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    storeConversationTicket($data, $g)->assertRedirect();
    $ticket = Ticket::query()->sole();
    attachTicketMessages($g, $ticket, [$m['m3']->id])->assertRedirect();

    $messages = inertiaGet(route('conversations.show', $g))->json('props.thread.messages');
    $badges = collect($messages)->mapWithKeys(fn (array $message): array => [$message['id'] => $message['tickets']]);
    $detail = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');

    expect($badges[$m['m1']->id])->toBe([['id' => $ticket->id, 'number' => 'SAV-000001', 'status' => 'new']])
        ->and($badges[$m['m3']->id])->toBe([['id' => $ticket->id, 'number' => 'SAV-000001', 'status' => 'new']])
        ->and($badges[$m['m4']->id])->toBe([])
        ->and(array_column($detail['linkedMessages'], 'id'))->toBe([$m['m1']->id, $m['m2']->id, $m['m3']->id])
        ->and($detail['ticket']['conversationId'])->toBe($g->id);
});
