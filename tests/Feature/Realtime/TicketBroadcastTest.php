<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Realtime\Enums\RealtimeEvent;
use App\Domain\Realtime\Events\ConversationUpdate;
use App\Domain\Realtime\Events\TicketUpdate;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketUpdated;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TicketFactory;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

/*
 * Temps réel des tickets et des affectations (Q63, Q73, E05-REQ-20..22, INV-1,
 * INV-4) : le domaine s'exécute pour de bon, seule la diffusion est interceptée.
 */

beforeEach(fn () => resetTicketNumbers());

function fakeTicketBroadcasts(): void
{
    Event::fake([TicketUpdate::class, ConversationUpdate::class]);
}

/**
 * Signaux de tickets, dans l'ordre : `[type, id, ticketId, canaux préfixés]`.
 *
 * @return list<array{0: string, 1: int, 2: int, 3: list<string>}>
 */
function ticketSignals(): array
{
    return Event::dispatched(TicketUpdate::class)
        ->map(fn (array $pair): array => [
            $pair[0]->broadcastAs(),
            $pair[0]->broadcastWith()['id'],
            $pair[0]->broadcastWith()['ticketId'],
            array_map(fn ($channel): string => $channel->name, $pair[0]->broadcastOn()),
        ])
        ->values()
        ->all();
}

/**
 * Signaux `conversation.assigned` : `[type, id, conversationId, canaux préfixés]`.
 *
 * @return list<array{0: string, 1: int, 2: int, 3: list<string>}>
 */
function assignmentSignals(): array
{
    return Event::dispatched(ConversationUpdate::class)
        ->filter(fn (array $pair): bool => $pair[0]->broadcastAs() === RealtimeEvent::ConversationAssigned->value)
        ->map(fn (array $pair): array => [
            $pair[0]->broadcastAs(),
            $pair[0]->broadcastWith()['id'],
            $pair[0]->broadcastWith()['conversationId'],
            array_map(fn ($channel): string => $channel->name, $pair[0]->broadcastOn()),
        ])
        ->values()
        ->all();
}

it('sends exactly one signal per action, and nothing on a conversation channel (E05-REQ-21)', function () {
    fakeTicketBroadcasts();
    $data = ticketConversation();
    ['admin' => $admin, 'mamy' => $mamy] = $data['users'];
    ['Support' => $support, 'Direction' => $direction] = $data['teams'];
    $g = $data['conversations']['G'];
    $fanja = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Fanja']);
    $support->members()->attach($fanja);

    $this->actingAs($fanja);
    storeConversationTicket($data, $g, [
        'team_id' => $direction->id,
        'assigned_user_id' => $mamy->id,
        'message_ids' => [$data['messages']['m3']->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $ticket = Ticket::query()->sole();

    $this->actingAs($admin);
    $this->put(route('tickets.update', $ticket), editPayload(['title' => 'Autre titre']))->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::Open->value])->assertRedirect();
    attachTicketMessages($g, $ticket, [$data['messages']['m1']->id, $data['messages']['m2']->id])->assertRedirect()->assertSessionHasNoErrors();
    storeTicketComment($ticket)->assertRedirect()->assertSessionHasNoErrors();

    $channels = ["private-team.{$direction->id}.tickets", "private-user.{$mamy->id}", "private-user.{$fanja->id}"];
    $commentId = $ticket->comments()->sole()->id;

    expect(ticketSignals())->toBe([
        ['ticket.created', $ticket->id, $ticket->id, $channels],
        ['ticket.updated', $ticket->id, $ticket->id, $channels],
        ['ticket.status_changed', $ticket->id, $ticket->id, $channels],
        ['ticket.messages_added', $ticket->id, $ticket->id, $channels],
        ['ticket.comment_added', $commentId, $ticket->id, $channels],
    ]);
    Event::assertNotDispatched(ConversationUpdate::class);
});

it('signals a creation with an assignee once, as a creation only (Q71 §7)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['agent' => $hery, 'fanja' => $fanja] = $data['users'];
    $support = $data['teams']['Support'];
    $this->actingAs($hery);

    $this->post(route('tickets.store'), ['title' => 'Livrer', 'team_id' => $support->id, 'assigned_user_id' => $fanja->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    $ticket = Ticket::query()->latest('id')->firstOrFail();

    expect(ticketSignals())->toBe([['ticket.created', $ticket->id, $ticket->id, [
        "private-team.{$support->id}.tickets",
        "private-user.{$fanja->id}",
        "private-user.{$hery->id}",
    ]]]);
});

it('signals each channel once and never a missing assignee', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['agent' => $hery, 'admin' => $admin] = $data['users'];
    $support = $data['teams']['Support'];
    $owned = openTicket($hery, $support, $hery);

    TicketUpdated::dispatch($owned->id, ['title']);
    TicketUpdated::dispatch($data['tickets']['F']->id, ['title']);

    expect(array_column(ticketSignals(), 3))->toBe([
        ["private-team.{$support->id}.tickets", "private-user.{$hery->id}"],
        ["private-team.{$support->id}.tickets", "private-user.{$admin->id}"],
    ]);
});

it('drops the personal channel of a deactivated assignee or requester and keeps the team (E05-REQ-21)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['agent' => $hery, 'admin' => $admin] = $data['users'];
    $hery->forceFill(['is_active' => false])->save();
    $admin->forceFill(['is_active' => false])->save();

    TicketUpdated::dispatch($data['tickets']['T']->id, ['title']);

    expect(array_column(ticketSignals(), 3))->toBe([["private-team.{$data['teams']['Support']->id}.tickets"]]);
});

it('keeps the team signal when the recipient check fails, and logs only ids', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['agent' => $hery, 'admin' => $admin] = $data['users'];
    $ticket = $data['tickets']['T'];
    $logged = captureLogs();
    User::retrieved(function (): never {
        throw new RuntimeException('http://db/?auth_signature=SIG');
    });

    TicketUpdated::dispatch($ticket->id, ['title']);

    expect(array_column(ticketSignals(), 3))->toBe([["private-team.{$data['teams']['Support']->id}.tickets"]])
        ->and(array_map(fn (MessageLogged $log): array => [$log->level, $log->message, $log->context], $logged->getArrayCopy()))->toBe([
            ['warning', 'Realtime recipient check failed', ['ticket_id' => $ticket->id, 'user_id' => $hery->id]],
            ['warning', 'Realtime recipient check failed', ['ticket_id' => $ticket->id, 'user_id' => $admin->id]],
        ]);
});

it('ignores a ticket event whose ticket no longer exists', function () {
    fakeTicketBroadcasts();

    TicketUpdated::dispatch(999999, ['title']);

    Event::assertNotDispatched(TicketUpdate::class);
});

it('signals nothing when nothing changes (E05-REQ-21)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['admin']);
    $ticket = createEditableTicket($data);
    storeConversationTicket($data, $data['conversations']['G'])->assertRedirect();
    $linked = Ticket::query()->latest('id')->firstOrFail();
    fakeTicketBroadcasts();

    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::New->value])->assertRedirect();
    $this->put(route('tickets.update', $ticket), editPayload())->assertRedirect();
    attachTicketMessages($data['conversations']['G'], $linked, [$data['messages']['m1']->id]);
    putTicketAssignment($ticket, ['team_id' => $ticket->team_id, 'assigned_user_id' => null]);

    Event::assertNotDispatched(TicketUpdate::class);
});

it('signals nothing when the transaction rolls back (E05-REQ-21)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    $this->actingAs($data['users']['admin']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    $this->put(route('tickets.status.update', $data['tickets']['T']), ['status' => TicketStatus::Resolved->value])->assertStatus(500);

    Event::assertNotDispatched(TicketUpdate::class);
});

it('keeps the action, its redirect and its toast when Reverb is down, logging ids only (Q49 §3)', function () {
    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request): never
        {
            throw new BroadcastException('unused');
        }

        public function validAuthenticationResponse($request, $result): never
        {
            throw new BroadcastException('unused');
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('http://reverb/apps/x?auth_signature=SIG');
        }
    });
    config(['broadcasting.default' => 'failing', 'broadcasting.connections.failing' => ['driver' => 'failing']]);
    $data = assignmentTickets();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['admin']);
    $logged = captureLogs();

    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::Resolved->value])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Statut mis à jour.']);

    $warnings = array_values(array_filter($logged->getArrayCopy(), fn (MessageLogged $log): bool => $log->message === 'Realtime broadcast failed'
        && $log->context['event'] === 'ticket.status_changed'));

    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved)
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['event' => 'ticket.status_changed', 'id' => $ticket->id, 'ticket_id' => $ticket->id])
        ->and(json_encode(array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $logged->getArrayCopy())))->not->toContain('SIG');
});

it('tells the former team and assignee of a moved ticket once, then no longer (E05-REQ-22)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['admin' => $admin, 'agent' => $hery, 'lova' => $lova] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $ticket = $data['tickets']['T'];
    $this->actingAs($admin);

    putTicketAssignment($ticket, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::Open->value])->assertRedirect();

    expect(ticketSignals())->toBe([
        ['ticket.assigned', $ticket->id, $ticket->id, [
            "private-team.{$logistique->id}.tickets",
            "private-team.{$support->id}.tickets",
            "private-user.{$lova->id}",
            "private-user.{$admin->id}",
            "private-user.{$hery->id}",
        ]],
        ['ticket.status_changed', $ticket->id, $ticket->id, [
            "private-team.{$logistique->id}.tickets",
            "private-user.{$lova->id}",
            "private-user.{$admin->id}",
        ]],
    ]);
});

it('does not signal a deactivated former assignee (Q73 §2)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['admin' => $admin, 'agent' => $hery, 'lova' => $lova] = $data['users'];
    $hery->forceFill(['is_active' => false])->save();
    $this->actingAs($admin);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $lova->id])->assertRedirect();

    expect(ticketSignals()[0][3])->not->toContain("private-user.{$hery->id}");
});

it('signals the team once for a reassignment inside it, and a self-assignment (E05-REQ-22)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['admin' => $admin, 'agent' => $hery, 'fanja' => $fanja] = $data['users'];
    $support = $data['teams']['Support'];
    ['T' => $t, 'F' => $f] = $data['tickets'];

    $this->actingAs($admin);
    putTicketAssignment($t, ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertRedirect();
    $this->actingAs($hery);
    takeTicket($f)->assertRedirect();

    expect(ticketSignals())->toBe([
        ['ticket.assigned', $t->id, $t->id, [
            "private-team.{$support->id}.tickets",
            "private-user.{$fanja->id}",
            "private-user.{$admin->id}",
            "private-user.{$hery->id}",
        ]],
        ['ticket.assigned', $f->id, $f->id, [
            "private-team.{$support->id}.tickets",
            "private-user.{$hery->id}",
            "private-user.{$admin->id}",
        ]],
    ]);
});

it('signals a moved conversation on itself, both lists and both agents (E05-REQ-22)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['admin' => $admin, 'agent' => $hery, 'lova' => $lova] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $c = $data['conversations']['C'];
    $this->actingAs($admin);

    putAssignment($c, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])->assertRedirect()->assertSessionHasNoErrors();

    expect(assignmentSignals())->toBe([['conversation.assigned', $c->id, $c->id, [
        "private-conversation.{$c->id}",
        "private-team.{$logistique->id}.conversations",
        "private-team.{$support->id}.conversations",
        "private-user.{$lova->id}",
        "private-user.{$hery->id}",
    ]]]);
});

it('signals the unrouted list when a conversation without a team gets one (E05-REQ-22)', function () {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    $support = $data['teams']['Support'];
    $n = $data['conversations']['N'];
    $this->actingAs($data['users']['admin']);

    putAssignment($n, ['team_id' => $support->id, 'assigned_user_id' => null])->assertRedirect()->assertSessionHasNoErrors();

    expect(assignmentSignals())->toBe([['conversation.assigned', $n->id, $n->id, [
        "private-conversation.{$n->id}",
        "private-team.{$support->id}.conversations",
        'private-conversations.unrouted',
    ]]]);
});

it('does not signal a former conversation assignee who is deactivated or may not read conversations (Q73 §2)', function (string $who) {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    $former = $who === 'intervenant' ? $data['users']['intervenant'] : $data['users']['ancien'];
    $c = $data['conversations']['C'];

    ConversationAssigned::dispatch($c->id, $data['users']['admin']->id, $data['teams']['Support']->id, $former->id, $data['teams']['Support']->id, null);

    expect(assignmentSignals()[0][3])->toBe(["private-conversation.{$c->id}", "private-team.{$data['teams']['Support']->id}.conversations"]);
})->with(['intervenant', 'deactivated']);

it('signals a personal channel if and only if the account is active and sees the element (INV-1, E05-REQ-22)', function (RoleName $role, bool $member, bool $active) {
    fakeTicketBroadcasts();
    $data = assignmentTickets();
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $admin = $data['users']['admin'];
    $user = User::factory()->withRole($role)->create(['is_active' => $active]);

    if ($member) {
        $logistique->members()->attach($user);
    }

    // Conversation et ticket de Logistique affectés au compte.
    $chat = TelegramChatFactory::new()->private()->create([
        'telegram_bot_id' => $data['conversations']['C']->chat->telegram_bot_id,
        'telegram_chat_id' => 9990001,
    ]);
    $conversation = ConversationFactory::new()->forChat($chat)->inTeam($logistique)->assignedTo($user)->create();
    $ticket = TicketFactory::new()->inTeam($logistique)->assignedTo($user)->createdBy($admin)->create();

    ConversationAssigned::dispatch($conversation->id, $admin->id, $support->id, null, $logistique->id, $user->id);
    TicketAssigned::dispatch($ticket->id, $admin->id, $support->id, null, $logistique->id, $user->id);

    $channel = "private-user.{$user->id}";
    $seesTicket = $active && Ticket::query()->visibleTo($user)->whereKey($ticket->id)->exists();
    $seesConversation = $active && Conversation::query()->visibleTo($user)->whereKey($conversation->id)->exists();

    expect(in_array($channel, ticketSignals()[0][3], true))->toBe($seesTicket)
        ->and(in_array($channel, assignmentSignals()[0][3], true))->toBe($seesConversation);
})->with([RoleName::Admin, RoleName::Supervisor, RoleName::Agent, RoleName::Intervenant, RoleName::Observer])
    ->with(['member' => true, 'outsider' => false])
    ->with(['active' => true, 'deactivated' => false]);

it('sends only ids and the event name, never a title, a text or a name (INV-4)', function () {
    $data = ticketConversation();
    $this->actingAs($data['users']['admin']);
    $data['users']['mamy']->forceFill(['name' => 'Nom Secret'])->save();
    $data['customers']['boutique']->forceFill(['name' => 'Client Secret'])->save();
    $data['messages']['m1']->forceFill(['content' => 'Texte secret'])->save();
    $data['messages']['m2']->forceFill(['content' => 'Texte secret'])->save();
    $g = $data['conversations']['G'];
    fakeTicketBroadcasts();
    $logged = captureLogs();

    storeConversationTicket($data, $g, ['title' => 'Titre secret', 'description' => 'Description secrète'])->assertRedirect()->assertSessionHasNoErrors();
    $ticket = Ticket::query()->sole();
    $this->put(route('tickets.update', $ticket), editPayload([
        'title' => 'Autre titre secret',
        'customer_id' => $data['customers']['boutique']->id,
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::Open->value])->assertRedirect();
    attachTicketMessages($g, $ticket, [$data['messages']['m3']->id])->assertRedirect()->assertSessionHasNoErrors();
    storeTicketComment($ticket, ['body' => 'Commentaire secret'])->assertRedirect()->assertSessionHasNoErrors();
    putTicketAssignment($ticket, ['team_id' => $data['teams']['Direction']->id, 'assigned_user_id' => $data['users']['mamy']->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    putAssignment($g, ['team_id' => $data['teams']['Direction']->id, 'assigned_user_id' => $data['users']['mamy']->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    $updates = [...Event::dispatched(TicketUpdate::class), ...Event::dispatched(ConversationUpdate::class)];
    expect(count($updates))->toBe(7);
    $seen = [];

    foreach ($updates as [$update]) {
        $payload = $update->broadcastWith();
        $channels = array_map(fn ($channel): string => $channel->name, $update->broadcastOn());

        expect(array_keys($payload))->toBe(['type', 'id', $update instanceof TicketUpdate ? 'ticketId' : 'conversationId'])
            ->and($payload['id'])->toBeInt()
            ->and(RealtimeEvent::tryFrom($payload['type']))->not->toBeNull();
        $seen[] = [$payload, $channels, $update->broadcastAs()];
    }

    $realtimeLogs = array_filter($logged->getArrayCopy(), fn (MessageLogged $log): bool => str_starts_with($log->message, 'Realtime'));
    $json = json_encode([$seen, array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $realtimeLogs)], JSON_UNESCAPED_UNICODE);

    foreach (['secret', 'Secret', 'secrète'] as $secret) {
        expect($json)->not->toContain($secret);
    }
});

it('keeps the ticket realtime free of role names (INV-1)', function (string $file) {
    expect((string) file_get_contents(base_path($file)))->not->toContain('RoleName');
})->with([
    'app/Broadcasting/TeamTicketsChannel.php',
    'app/Domain/Realtime/BroadcastRealtimeEvents.php',
]);
