<?php

use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => resetTicketNumbers());

it('lists only the visible tickets of the conversation, newest first, in the context panel (E04-REQ-39, E04-REQ-40)', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['admin']);

    $t1 = TicketFactory::new()->inTeam($data['teams']['Support'])->forConversation($g)->createdAt(Carbon::parse('2026-12-10 08:00:00', 'UTC'))->create(['title' => 'Premier', 'ticket_number' => 'SAV-000001']);
    $t3 = TicketFactory::new()->inTeam($data['teams']['Direction'])->createdBy($data['users']['admin'])->forConversation($g)->createdAt(Carbon::parse('2026-12-11 08:00:00', 'UTC'))->create(['title' => 'Direction', 'ticket_number' => 'SAV-000003']);
    TicketFactory::new()->inTeam($data['teams']['Support'])->forConversation($data['conversations']['O'])->create(['title' => 'Autre conversation']);
    DB::table('ticket_messages')->insert([
        ['ticket_id' => $t1->id, 'message_id' => $m['m1']->id],
        ['ticket_id' => $t3->id, 'message_id' => $m['m1']->id],
    ]);

    $panel = fn () => inertiaGet(route('conversations.show', $g))->assertOk()->json('props.conversationTickets');

    $admin = $panel();
    expect($admin['total'])->toBe(2)
        ->and($admin['data'])->toBe([
            ['id' => $t3->id, 'number' => 'SAV-000003', 'title' => 'Direction', 'status' => 'new'],
            ['id' => $t1->id, 'number' => 'SAV-000001', 'title' => 'Premier', 'status' => 'new'],
        ]);

    $this->actingAs($data['users']['agent']);
    $agent = $panel();
    expect($agent['total'])->toBe(1)
        ->and(array_column($agent['data'], 'id'))->toBe([$t1->id]);
});

it('caps the panel at the 50 newest tickets and still counts all of them (E04-REQ-40)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['admin']);

    $tickets = collect(range(1, 52))->map(fn (int $day) => TicketFactory::new()
        ->inTeam($data['teams']['Support'])
        ->forConversation($g)
        ->createdAt(Carbon::parse('2026-01-01 08:00:00', 'UTC')->addDays($day))
        ->create());

    $panel = inertiaGet(route('conversations.show', $g))->json('props.conversationTickets');

    expect($panel['total'])->toBe(52)
        ->and(array_column($panel['data'], 'id'))->toBe($tickets->reverse()->take(50)->pluck('id')->all());
});

it('reads no ticket and no team option for the observer, who still sees badges (E04-REQ-27)', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $ticket = TicketFactory::new()->inTeam($data['teams']['Support'])->forConversation($g)->create();
    DB::table('ticket_messages')->insert(['ticket_id' => $ticket->id, 'message_id' => $data['messages']['m1']->id]);
    $this->actingAs($data['users']['observer']);

    $props = inertiaGet(route('conversations.show', $g))->assertOk()->json('props');

    expect($props['teamOptions'])->toBe([])
        ->and($props['conversationTickets']['total'])->toBe(1)
        ->and(collect($props['thread']['messages'])->firstWhere('id', $data['messages']['m1']->id)['tickets'])->toHaveCount(1)
        ->and($props['conversation']['can']['createTicket'])->toBeFalse();
});

it('keeps notes out of the thread badges and never badges an unlinked message', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    $messages = collect(inertiaGet(route('conversations.show', $g))->json('props.thread.messages'));

    expect($messages->pluck('tickets')->flatten(1)->all())->toBe([])
        ->and($messages->firstWhere('id', $data['messages']['n1']->id)['senderCustomers'])->toBe([]);
});

it('reloads only the thread with its badges and customers on a partial visit', function () {
    $data = ticketConversation();
    $g = $data['conversations']['G'];
    $this->actingAs($data['users']['agent']);

    $response = $this->get(route('conversations.show', $g), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'thread',
    ])->assertOk();

    expect($response->json('props.thread.messages.0.tickets'))->toBe([])
        ->and($response->json('props'))->not->toHaveKey('conversationTickets');
});
