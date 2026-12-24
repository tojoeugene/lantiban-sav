<?php

use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Storage;

/*
 * L'accès suit le ticket après une réaffectation (R17, Q60, Q71 §5, INV-1) :
 * perdu, gardé et gagné, par la vraie route d'affectation.
 */

beforeEach(function () {
    resetTicketNumbers();
    Storage::fake('attachments');
});

/**
 * L'administrateur réaffecte le ticket, puis rend la main à `$then`.
 *
 * @param  array<string, mixed>  $data  résultat de `intervenantTicket()`
 */
function adminReassigns(array $data, Ticket $ticket, string $team, ?string $assignee, string $then): void
{
    test()->actingAs($data['users']['admin']);
    putTicketAssignment($ticket, [
        'team_id' => $data['teams'][$team]->id,
        'assigned_user_id' => $assignee === null ? null : $data['users'][$assignee]->id,
    ])->assertRedirect()->assertSessionHasNoErrors();
    test()->actingAs($data['users'][$then]);
}

it('closes everything to the former assignee as soon as the ticket leaves their perimeter (E05-REQ-10)', function () {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $file = $data['attachments']['m2'];
    $this->actingAs($data['users']['intervenant']);
    inertiaGet(route('tickets.show', $ticket))->assertOk();
    $this->get(route('attachments.download', $file))->assertOk();
    expect(inertiaGet(route('tickets.index'))->assertOk()->json('props.navigation.openTickets'))->toBe(1);

    adminReassigns($data, $ticket, 'Direction', null, 'intervenant');

    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
    $this->put(route('tickets.status.update', $ticket), ['status' => 'pending'])->assertNotFound();
    storeTicketComment($ticket)->assertNotFound();
    $this->get(route('attachments.download', $file))->assertNotFound();
    $this->get(route('attachments.preview', $file))->assertNotFound();

    $props = inertiaGet(route('tickets.index'))->assertOk()->json('props');
    expect($props['tickets']['data'])->toBe([])
        ->and($props['navigation']['openTickets'])->toBe(0);
});

it('keeps the detail and the file while the former assignee stays in the perimeter (E05-REQ-10)', function (string $reason) {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $intervenant = $data['users']['intervenant'];

    if ($reason === 'requester') {
        $ticket->forceFill(['created_by' => $intervenant->id])->save();
    } elseif ($reason === 'member of the new team') {
        $data['teams']['Direction']->members()->attach($intervenant->id);
    }

    $reason === 'same team'
        ? adminReassigns($data, $ticket, 'Support', 'agent', 'intervenant')
        : adminReassigns($data, $ticket, 'Direction', null, 'intervenant');

    inertiaGet(route('tickets.show', $ticket))->assertOk();
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertOk();
})->with(['requester', 'member of the new team', 'same team']);

it('opens the ticket, its history, comments and linked files to the new team, not the conversation (E05-REQ-10, Q71)', function () {
    $data = intervenantTicket();
    $ticket = $data['tickets']['T'];
    $this->actingAs($data['users']['intervenant']);
    storeTicketComment($ticket, ['body' => 'Client rappelé'])->assertRedirect();

    $this->actingAs($data['users']['mamy']);
    inertiaGet(route('tickets.show', $ticket))->assertNotFound();
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertNotFound();

    adminReassigns($data, $ticket, 'Direction', 'mamy', 'mamy');

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props');
    expect(array_column($props['comments'], 'body'))->toBe(['Client rappelé'])
        ->and(array_column($props['history'], 'sentence'))->toContain('a ajouté un commentaire')
        ->and($props['ticket']['conversationId'])->toBeNull();
    $this->get(route('attachments.download', $data['attachments']['m2']))->assertOk();
    inertiaGet(route('conversations.show', $data['conversations']['G']))->assertNotFound();
});
