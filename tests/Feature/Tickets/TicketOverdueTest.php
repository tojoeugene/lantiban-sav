<?php

use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Schema;

beforeEach(fn () => resetTicketNumbers());

/**
 * « En retard » du détail, tel que le serveur l'envoie.
 */
function detailOverdue(Ticket $ticket): bool
{
    return inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.ticket.overdue');
}

it('is overdue from the first minute after the due day in the display timezone (E04-REQ-49)', function () {
    $data = ticketPerimeter();
    config(['sav.display_timezone' => 'Indian/Antananarivo']);
    $ticket = createEditableTicket($data, ['due_at' => '2026-12-10']);
    $this->actingAs($data['users']['agent']);

    // 23:59 à Madagascar le 10 : l'échéance est encore aujourd'hui.
    $this->travelTo('2026-12-10 20:59:00 UTC');
    expect(Ticket::query()->overdue()->pluck('id')->all())->toBe([])
        ->and(detailOverdue($ticket))->toBeFalse();

    // 00:00 à Madagascar le 11 : en retard, alors qu'il est encore le 10 en UTC.
    $this->travelTo('2026-12-10 21:00:00 UTC');
    expect(Ticket::query()->overdue()->pluck('id')->all())->toBe([$ticket->id])
        ->and(detailOverdue($ticket))->toBeTrue();
});

it('is no longer overdue once resolved or closed, nor without due date (E04-REQ-49)', function () {
    $data = ticketPerimeter();
    $ticket = createEditableTicket($data, ['due_at' => '2026-12-10']);
    $this->actingAs($data['users']['agent']);
    $this->travelTo('2026-12-15 08:00:00 UTC');
    expect(detailOverdue($ticket))->toBeTrue();

    $this->put(route('tickets.status.update', $ticket), ['status' => 'resolved'])->assertRedirect();
    expect(detailOverdue($ticket))->toBeFalse();

    $this->put(route('tickets.status.update', $ticket), ['status' => 'closed'])->assertRedirect();
    expect(detailOverdue($ticket))->toBeFalse();

    $this->put(route('tickets.status.update', $ticket), ['status' => 'open'])->assertRedirect();
    expect(detailOverdue($ticket))->toBeTrue();

    $this->put(route('tickets.update', $ticket), editPayload(['due_at' => '']))->assertRedirect();
    expect(detailOverdue($ticket))->toBeFalse()
        ->and(Ticket::query()->overdue()->count())->toBe(0);
});

it('never stores an overdue flag (AD-15)', function () {
    $columns = Schema::getColumnListing('tickets');

    expect(collect($columns)->filter(fn (string $column): bool => str_contains($column, 'overdue') || str_contains($column, 'late')))->toBeEmpty();
});
