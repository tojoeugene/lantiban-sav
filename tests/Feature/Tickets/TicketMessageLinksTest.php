<?php

use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\TicketMessageLinks;
use Database\Factories\TicketFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @param  array<string, mixed>  $data
 */
function linkedTicket(array $data, bool $withConversation = true): Ticket
{
    return TicketFactory::new()
        ->inTeam($data['teams']['Support'])
        ->state($withConversation ? ['conversation_id' => $data['conversations']['G']->id] : [])
        ->create();
}

it('stores one link per ticket and message, enforced by a unique index (INV-6)', function () {
    $indexes = DB::select("select indexdef from pg_indexes where tablename = 'ticket_messages'");

    expect(collect($indexes)->pluck('indexdef')->implode("\n"))
        ->toContain('UNIQUE INDEX')
        ->toContain('(ticket_id, message_id)')
        ->toContain('(message_id)');
});

it('refuses to run outside a transaction', function () {
    $data = ticketConversation();
    $ticket = linkedTicket($data);
    $links = app(TicketMessageLinks::class);

    // Les tests tournent dans une transaction : on la quitte le temps de l'appel.
    $level = DB::transactionLevel();
    for ($i = 0; $i < $level; $i++) {
        DB::rollBack();
    }

    try {
        expect(fn () => $links->attach($ticket, [$data['messages']['m1']->id]))->toThrow(LogicException::class);
    } finally {
        for ($i = 0; $i < $level; $i++) {
            DB::beginTransaction();
        }
    }
});

it('refuses a note, a message of another conversation, an unknown id and a ticket without conversation (R31)', function (string $case) {
    $data = ticketConversation();
    $m = $data['messages'];
    $ticket = linkedTicket($data, $case !== 'no conversation');
    $ids = match ($case) {
        'note' => [$m['m1']->id, $m['n1']->id],
        'other conversation' => [$m['o1']->id],
        'unknown' => [999999],
        'no conversation' => [$m['m1']->id],
        'empty' => [],
    };

    DB::transaction(function () use ($ticket, $ids) {
        expect(fn () => app(TicketMessageLinks::class)->attach($ticket, $ids))->toThrow(ValidationException::class, 'Ces messages ne peuvent pas être liés à un ticket.');
    });

    expect(DB::table('ticket_messages')->count())->toBe(0);
})->with(['note', 'other conversation', 'unknown', 'no conversation', 'empty']);

it('returns only the ids really inserted, ascending, and ignores existing links', function () {
    $data = ticketConversation();
    $m = $data['messages'];
    $ticket = linkedTicket($data);
    $links = app(TicketMessageLinks::class);

    $first = DB::transaction(fn () => $links->attach($ticket, [$m['m3']->id, $m['m1']->id]));
    $second = DB::transaction(fn () => $links->attach($ticket, [$m['m1']->id, $m['m4']->id, $m['m4']->id]));
    $third = DB::transaction(fn () => $links->attach($ticket, [$m['m1']->id]));

    expect($first)->toBe([$m['m1']->id, $m['m3']->id])
        ->and($second)->toBe([$m['m4']->id])
        ->and($third)->toBe([])
        ->and(DB::table('ticket_messages')->count())->toBe(3);
});
