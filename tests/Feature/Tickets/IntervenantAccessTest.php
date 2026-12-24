<?php

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Contracts\LinkedMessageAccess;
use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketComment;
use App\Domain\Tickets\Queries\LinkedMessages;
use App\Domain\Tickets\Queries\VisibleTicketMessages;
use Database\Factories\TicketFactory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Story 4.7 (R17, Q60, INV-1) : l'intervenant suit ses tickets et lit les seuls
 * messages liés, jamais la conversation. Chaque chemin de lecture est vérifié.
 */

beforeEach(function () {
    resetTicketNumbers();
    Storage::fake('attachments');
});

/**
 * Props du détail du ticket pour l'utilisateur connecté.
 *
 * @return array<string, mixed>
 */
function ticketProps(Ticket $ticket): array
{
    return inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');
}

/**
 * Identifiants des messages de la portée élargie, triés.
 *
 * @return list<int>
 */
function widenedMessageIds(User $user): array
{
    return Message::query()->visibleTo($user)->orderBy('messages.id')->pluck('messages.id')->all();
}

/**
 * @param  array<string, Message>  $messages
 * @param  list<string>  $keys
 * @return list<int>
 */
function idsOf(array $messages, array $keys): array
{
    return array_map(fn (string $key): int => $messages[$key]->id, $keys);
}

it('shows the intervener only the linked messages, and nothing of the rest of the conversation (E04-REQ-63)', function () {
    $data = intervenantTicket();
    $this->actingAs($data['users']['intervenant']);

    $props = ticketProps($data['tickets']['T']);

    expect(array_column($props['linkedMessages'], 'id'))->toBe(idsOf($data['messages'], ['m1', 'm2']))
        ->and($props['linkedMessages'][0])->toMatchArray([
            'author' => 'Lova',
            'sentAt' => '2026-12-18T08:01:00Z',
            'content' => 'Mon compte pub est suspendu',
        ])
        ->and($props['linkedMessages'][1]['content'])->toBe('Voici la capture')
        ->and($props['linkedMessages'][1]['attachments'][0])->toMatchArray([
            'id' => $data['attachments']['m2']->id,
            'name' => 'pixel.png',
            'previewable' => true,
        ])
        ->and($props['ticket']['conversationId'])->toBeNull()
        ->and($props['ticket']['hasConversation'])->toBeTrue();

    $json = json_encode($props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    foreach (['Une relance', 'Moi aussi', 'Note interne confidentielle', 'Nous regardons cela', 'facture.pdf', 'notes.txt'] as $hidden) {
        expect($json)->not->toContain($hidden);
    }
});

it('sends a linked message with the whitelisted keys only (Q60 §1)', function () {
    $data = intervenantTicket();

    foreach (['intervenant', 'agent'] as $who) {
        $this->actingAs($data['users'][$who]);

        expect(array_keys(ticketProps($data['tickets']['T'])['linkedMessages'][0]))
            ->toBe(['id', 'direction', 'type', 'author', 'sentAt', 'content', 'notice', 'replyTo', 'attachments'], $who);
    }
});

it('keeps the linked messages for a ticket visible by assignment only, then by request only (E04-REQ-63)', function () {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $intervenant = $data['users']['intervenant'];
    $this->actingAs($intervenant);
    $expected = idsOf($data['messages'], ['m1', 'm2']);

    $ticket->forceFill(['team_id' => $data['teams']['Logistique']->id])->save();
    expect(array_column(ticketProps($ticket)['linkedMessages'], 'id'))->toBe($expected)
        ->and(widenedMessageIds($intervenant))->toBe($expected);

    $ticket->forceFill(['assigned_user_id' => null, 'created_by' => $intervenant->id])->save();
    expect(array_column(ticketProps($ticket)['linkedMessages'], 'id'))->toBe($expected)
        ->and(widenedMessageIds($intervenant))->toBe($expected);
});

it('gives a supervisor of another team the linked message and not the conversation (E04-REQ-63)', function () {
    $data = intervenantTicket();
    $this->actingAs($data['users']['mamy']);

    $props = ticketProps($data['tickets']['X']);

    expect(array_column($props['linkedMessages'], 'id'))->toBe(idsOf($data['messages'], ['m4']))
        ->and($props['ticket']['conversationId'])->toBeNull();
    inertiaGet(route('conversations.show', $data['conversations']['G']))->assertNotFound();
});

it('never shows an internal note, even linked in the database (INV-2)', function () {
    $data = intervenantTicket();
    linkTicketMessages($data['tickets']['T'], [$data['messages']['n1']]);
    $intervenant = $data['users']['intervenant'];
    $this->actingAs($intervenant);

    $props = ticketProps($data['tickets']['T']);

    expect(array_column($props['linkedMessages'], 'id'))->toBe(idsOf($data['messages'], ['m1', 'm2']))
        ->and(json_encode($props, JSON_THROW_ON_ERROR))->not->toContain('Note interne')
        ->and(widenedMessageIds($intervenant))->toBe(idsOf($data['messages'], ['m1', 'm2']));
});

it('leaves a message of a ticket that is not visible out of the widened scope and its file unreachable (E04-REQ-64)', function () {
    $data = intervenantTicket();
    $m = $data['messages'];
    $intervenant = $data['users']['intervenant'];
    $this->actingAs($intervenant);

    expect(widenedMessageIds($intervenant))->toBe(idsOf($m, ['m1', 'm2']));
    $this->get(route('attachments.download', $data['attachments']['m4']))->assertNotFound();
});

it('keeps both branches of the widened scope grouped, so chained filters still apply', function () {
    $data = intervenantTicket();
    $m = $data['messages'];
    $intervenant = $data['users']['intervenant'];
    $agent = $data['users']['agent'];
    $visible = fn (User $user) => Message::query()->visibleTo($user);

    expect($visible($intervenant)->whereKey($m['m4']->id)->exists())->toBeFalse()
        ->and($visible($intervenant)->whereKey($m['m3']->id)->exists())->toBeFalse()
        ->and($visible($intervenant)->where('messages.conversation_id', $data['conversations']['O']->id)->count())->toBe(0)
        ->and($visible($agent)->where('messages.conversation_id', $data['conversations']['L']->id)->count())->toBe(0)
        ->and($visible($agent)->whereKey($m['l1']->id)->exists())->toBeFalse()
        // Une condition posée avant la portée tient aussi.
        ->and(Message::query()->whereKey($m['m4']->id)->visibleTo($intervenant)->count())->toBe(0);
});

it('takes the linked branch from the ticket perimeter only: nothing without tickets.view (INV-1)', function () {
    $data = intervenantTicket();
    $user = $data['users']['intervenant'];
    $role = Mockery::mock(Role::class)->makePartial();
    $role->shouldReceive('hasPermission')->andReturnFalse();
    $user->setRelation('role', $role);

    expect((new VisibleTicketMessages)->messageIds($user, Perimeter::for($user))->count())->toBe(0)
        ->and(Message::query()->visibleTo($user)->count())->toBe(0);
});

it('does not load a quoted message that the reader cannot see (E04-REQ-64)', function () {
    $data = intervenantTicket();
    $intervenant = $data['users']['intervenant'];
    $this->actingAs($intervenant);

    $loaded = (new LinkedMessages)->handle($intervenant, Perimeter::for($intervenant), $data['tickets']['T']);
    $props = ticketProps($data['tickets']['T']);

    expect($loaded[1]->relationLoaded('replyTo'))->toBeTrue()
        ->and($loaded[1]->replyTo)->toBeNull()
        ->and($props['linkedMessages'][1]['replyTo'])->toBeNull()
        ->and(json_encode($props, JSON_THROW_ON_ERROR))->not->toContain('Une relance');
});

it('shows the quoted message to who reads it, through the conversation or another visible ticket (E04-REQ-64)', function () {
    $data = intervenantTicket();
    $quote = ['author' => 'Lova', 'excerpt' => 'Une relance'];

    $this->actingAs($data['users']['agent']);
    expect(ticketProps($data['tickets']['T'])['linkedMessages'][1]['replyTo'])->toBe($quote);

    $other = TicketFactory::new()->assignedTo($data['users']['intervenant'])->createdBy($data['users']['admin'])
        ->forConversation($data['conversations']['G'])->create();
    linkTicketMessages($other, [$data['messages']['m3']]);
    $this->actingAs($data['users']['intervenant']);

    expect(ticketProps($data['tickets']['T'])['linkedMessages'][1]['replyTo'])->toBe($quote);
});

it('never quotes an internal note', function () {
    $data = intervenantTicket();
    $data['messages']['m1']->forceFill(['reply_to_message_id' => $data['messages']['n1']->id])->save();
    $this->actingAs($data['users']['agent']);

    expect(ticketProps($data['tickets']['T'])['linkedMessages'][0]['replyTo'])->toBeNull();
});

it('serves the file of a linked message to the intervener, with the same headers (E04-REQ-65)', function () {
    $data = intervenantTicket();
    $file = $data['attachments']['m2'];
    $this->actingAs($data['users']['intervenant']);

    $download = $this->get(route('attachments.download', $file))->assertOk();
    $preview = $this->get(route('attachments.preview', $file))->assertOk();

    expect($download->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($download->headers->get('Content-Disposition'))->toBe('attachment; filename=pixel.png')
        ->and($download->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($download->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($preview->headers->get('Content-Type'))->toBe('image/png')
        ->and($preview->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($preview->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($preview->streamedContent())->toBe((string) file_get_contents(base_path('tests/Fixtures/files/pixel.png')));
});

it('answers 404 for the file of an unlinked message, like an unknown id (E04-REQ-65)', function (string $route) {
    $data = intervenantTicket();
    $this->actingAs($data['users']['intervenant']);

    $this->get(route($route, $data['attachments']['m3']))->assertNotFound();
    $this->get(route($route, $data['attachments']['m4']))->assertNotFound();
    $this->get(route($route, 999999))->assertNotFound();

    // L'agent, qui lit la conversation, garde l'accès.
    $this->actingAs($data['users']['agent']);
    $this->get(route($route, $data['attachments']['m3']))->assertOk();
})->with(['attachments.download', 'attachments.preview']);

it('closes the detail and the files as soon as the ticket leaves the perimeter (E04-REQ-65)', function () {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['intervenant']);
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertOk();

    $ticket->forceFill(['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])->save();

    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertNotFound();
    $this->get(route('attachments.preview', $data['attachments']['m2']))->assertNotFound();
});

it('keeps the detail and the files of a closed ticket (E04-REQ-65)', function () {
    $data = intervenantTicket();
    $data['tickets']['T']->forceFill(['status' => TicketStatus::Closed])->save();
    $this->actingAs($data['users']['intervenant']);

    expect(array_column(ticketProps($data['tickets']['T'])['linkedMessages'], 'id'))->toBe(idsOf($data['messages'], ['m1', 'm2']));
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertOk();
});

it('refuses the conversation pages to the intervener, without any message data (E04-REQ-66)', function () {
    $data = intervenantTicket();
    $this->actingAs($data['users']['intervenant']);

    foreach ([route('conversations.index'), route('conversations.show', $data['conversations']['G']), '/conversations/999999'] as $url) {
        $response = inertiaGet($url)->assertForbidden();

        expect($response->json('props'))->not->toHaveKeys(['conversations', 'conversation', 'thread'])
            ->and($response->getContent())->not->toContain('Mon compte pub est suspendu')->not->toContain('Une relance');
    }
});

it('refuses every conversation write to the intervener and writes nothing (E04-REQ-66)', function () {
    $data = intervenantTicket();
    $g = $data['conversations']['G'];
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['intervenant']);
    Queue::fake();
    $snapshot = fn (): array => [
        DB::table('messages')->orderBy('id')->get()->all(),
        DB::table('conversations')->orderBy('id')->get()->all(),
        DB::table('tickets')->orderBy('id')->get()->all(),
        DB::table('ticket_messages')->orderBy('ticket_id')->orderBy('message_id')->get()->all(),
    ];
    $before = $snapshot();

    storeReply($g)->assertForbidden();
    $this->post(route('conversations.replies.retry', [$g, $data['messages']['r1']]))->assertForbidden();
    storeNote($g)->assertForbidden();
    putStatus($g, 'closed')->assertForbidden();
    putPriority($g, 'high')->assertForbidden();
    storeConversationTicket($data, $g)->assertForbidden();
    attachTicketMessages($g, $ticket, [$data['messages']['m3']->id])->assertForbidden();

    expect($snapshot())->toEqual($before);
    Queue::assertNothingPushed();
});

it('refuses the conversation channels to the intervener (E04-REQ-66)', function () {
    $data = intervenantTicket();
    useReverbBroadcaster();
    $this->actingAs($data['users']['intervenant']);

    authorizeChannel("conversation.{$data['conversations']['G']->id}")->assertForbidden();
    authorizeChannel("team.{$data['teams']['Support']->id}.conversations")->assertForbidden();
    authorizeChannel('conversations.unrouted')->assertForbidden();
});

it('gives the intervener no conversation anywhere else, even for a ticket they requested (E04-REQ-66)', function () {
    $data = intervenantTicket();
    $intervenant = $data['users']['intervenant'];
    $data['tickets']['T']->forceFill(['created_by' => $intervenant->id])->save();
    $lova = $data['messages']['m1']->sender_participant_id;
    $this->actingAs($intervenant);

    $dashboard = inertiaGet(route('dashboard'))->assertOk()->json('props');

    expect($dashboard['navigation']['openConversations'])->toBeNull()
        ->and($dashboard['realtime']['conversations'])->toBe([])
        ->and($dashboard['realtime']['unrouted'])->toBeNull()
        ->and(inertiaGet(route('customers.show', $data['customers']['boutique']))->assertOk()->json('props.conversations'))->toBeNull()
        ->and(inertiaGet(route('participants.show', $lova))->assertOk()->json('props.conversations'))->toBeNull();
});

it('keeps Q60 §1 apart: who sees the conversation gets its link, who does not gets none (E04-REQ-63)', function () {
    $data = intervenantTicket();

    $this->actingAs($data['users']['agent']);
    expect(ticketProps($data['tickets']['T'])['ticket']['conversationId'])->toBe($data['conversations']['G']->id);

    $this->actingAs($data['users']['intervenant']);
    expect(ticketProps($data['tickets']['T'])['ticket']['conversationId'])->toBeNull();
});

it('lets the intervener follow the mission: set the ticket pending and comment (P07)', function () {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['intervenant']);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'pending'])->assertRedirect();
    storeTicketComment($ticket, ['body' => 'En attente du client'])->assertRedirect();

    $props = ticketProps($ticket);

    expect($props['ticket']['status'])->toBe('pending')
        ->and(array_column($props['comments'], 'body'))->toBe(['En attente du client'])
        ->and(TicketComment::query()->count())->toBe(1);
});

it('changes nothing for the agent: thread, unread, list and counter are the same with and without links', function () {
    $data = intervenantTicket();
    $g = $data['conversations']['G'];
    $data['conversations']['O']->forceFill(['unread_count' => 2])->save();
    $this->actingAs($data['users']['agent']);
    $read = function () use ($g): array {
        $props = inertiaGet(route('conversations.show', $g))->assertOk()->json('props');

        return [
            // Les pastilles de ticket suivent les liens : elles sont hors comparaison.
            'thread' => array_map(fn (array $message): array => [...$message, 'tickets' => []], $props['thread']['messages']),
            'list' => $props['conversations'],
            'counter' => $props['navigation']['openConversations'],
        ];
    };

    $linked = $read();
    DB::table('ticket_messages')->delete();
    $unlinked = $read();

    expect($linked)->toBe($unlinked)
        ->and(array_column($linked['thread'], 'id'))->toBe(idsOf($data['messages'], ['m1', 'm2', 'r1', 'n1', 'm3', 'm4']));
});

it('uses the widened scope only for the ticket detail and the files (E04-REQ-64)', function () {
    $data = intervenantTicket();
    $g = $data['conversations']['G'];
    $ticket = $data['tickets']['T'];
    $lova = $data['messages']['m1']->sender_participant_id;
    $spy = new class implements LinkedMessageAccess
    {
        public int $calls = 0;

        public function messageIds(User $user, Perimeter $perimeter): Builder
        {
            $this->calls++;

            return (new VisibleTicketMessages)->messageIds($user, $perimeter);
        }
    };
    app()->instance(LinkedMessageAccess::class, $spy);
    Queue::fake();

    $this->actingAs($data['users']['agent']);
    inertiaGet(route('conversations.index'))->assertOk();
    inertiaGet(route('conversations.show', $g))->assertOk();
    storeReply($g)->assertRedirect()->assertSessionHasNoErrors();
    storeConversationTicket($data, $g, ['message_ids' => [$data['messages']['m3']->id]])->assertRedirect()->assertSessionHasNoErrors();
    attachTicketMessages($g, $ticket, [$data['messages']['m4']->id])->assertRedirect()->assertSessionHasNoErrors();

    foreach (['admin', 'agent', 'intervenant'] as $who) {
        $this->actingAs($data['users'][$who]);
        inertiaGet(route('dashboard'))->assertOk();
        inertiaGet(route('customers.show', $data['customers']['boutique']))->assertOk();
        inertiaGet(route('participants.show', $lova))->assertOk();
        inertiaGet(route('tickets.index'))->assertOk();
    }

    expect($spy->calls)->toBe(0);

    $this->actingAs($data['users']['intervenant']);
    inertiaGet(route('tickets.show', $ticket))->assertOk();
    $detail = $spy->calls;
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertOk();

    expect($detail)->toBeGreaterThan(0)
        ->and($spy->calls)->toBeGreaterThan($detail);
});

it('runs the same number of queries for 2 and for 20 linked messages', function (string $who) {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users'][$who]);
    // Une citation lisible dès la mesure à 2 messages : sans elle, les relations de la citation ne se lisent pas.
    $data['messages']['m1']->forceFill(['reply_to_message_id' => $data['messages']['m2']->id])->save();
    $few = countQueries(route('tickets.show', $ticket));

    $quoted = $data['messages']['m1'];
    $added = [];
    foreach (range(1, 18) as $i) {
        $message = Message::factory()->for($data['conversations']['G'])->create([
            'sender_participant_id' => $quoted->sender_participant_id,
            'reply_to_message_id' => $quoted->id,
        ]);
        storedAttachment($data['conversations']['G'], 'pixel.png', ['message_id' => $message->id]);
        $added[] = $message;
    }
    linkTicketMessages($ticket, $added);

    $many = countQueries(route('tickets.show', $ticket));

    expect(ticketProps($ticket)['linkedMessages'])->toHaveCount(20)
        ->and($many)->toBe($few);
})->with(['intervenant', 'agent']);
