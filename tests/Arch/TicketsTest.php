<?php

use App\Domain\Realtime\BroadcastRealtimeEvents;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Events\TicketMessagesAdded;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Events\Dispatcher;

// INV-7 : l'équipe et le responsable d'un ticket ne s'écrivent que par le
// service d'affectation. INV-1 : toute lecture de ticket passe par `visibleTo`.

/**
 * @return array<string, string> chemin relatif à `app/` => contenu
 */
function ticketSources(string $prefix = ''): array
{
    $sources = [];

    foreach (appSources() as $path => $source) {
        if (str_starts_with($path, 'app/'.$prefix)) {
            $sources[$path] = $source;
        }
    }

    return $sources;
}

it('names ticket_assignments and TicketAssignment only under app/Domain/Assignments (INV-7)', function () {
    $offenders = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Domain/Assignments/')
            && (str_contains($source, 'ticket_assignments') || str_contains($source, 'TicketAssignment')),
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($offenders)->toBe([]);
});

it('keeps the team and the assignee out of the fillable attributes of a ticket (INV-7)', function () {
    $ticket = new Ticket;

    expect($ticket->isFillable('team_id'))->toBeFalse()
        ->and($ticket->isFillable('assigned_user_id'))->toBeFalse();
});

it('writes team_id and assigned_user_id nowhere in the ticket domain or the HTTP layer outside validation rules (INV-7)', function () {
    $offenders = [];

    foreach ([...ticketSources('Domain/Tickets/'), ...ticketSources('Http/')] as $path => $source) {
        // Les règles de validation nomment les champs sans rien écrire en base.
        if (str_starts_with($path, 'app/Http/Requests/')) {
            continue;
        }

        if (preg_match('/[\'"](team_id|assigned_user_id)[\'"]\s*=>/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('reads tickets only through visibleTo in the HTTP layer and the ticket queries (INV-1)', function () {
    $sources = [...ticketSources('Http/'), ...ticketSources('Domain/Tickets/Queries/')];
    $reads = 0;

    foreach ($sources as $path => $source) {
        $reads += preg_match_all('/Ticket::query\(\)/', $source);

        expect(preg_match_all('/Ticket::query\(\)(?!\s*->visibleTo\()/', $source))->toBe(0, $path);
    }

    expect($reads)->toBeGreaterThan(0);
});

it('dispatches TicketCreated after commit and does not broadcast it before Lot 5 (Q53 §6)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);

    expect(class_implements(TicketCreated::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys($listened))->not->toContain(TicketCreated::class)
        ->and((new ReflectionClass(TicketCreated::class))->getConstructor()?->getParameters()[0]->getName())->toBe('ticketId');
});

it('dispatches TicketMessagesAdded after commit with the ticket and message ids, and does not broadcast it (Q53 §6, Q56 §9)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);
    $parameters = array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), (new ReflectionClass(TicketMessagesAdded::class))->getConstructor()?->getParameters() ?? []);

    expect(class_implements(TicketMessagesAdded::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys($listened))->not->toContain(TicketMessagesAdded::class)
        ->and($parameters)->toBe(['ticketId', 'messageIds']);
});

it('names ticket_messages in app/ only under app/Domain/Tickets and inserts links only in TicketMessageLinks (R31)', function () {
    $named = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Domain/Tickets/') && str_contains($source, 'ticket_messages'),
        ARRAY_FILTER_USE_BOTH,
    ));
    $inserting = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => preg_match('/insert\s+into\s+ticket_messages/i', $source) === 1,
    ));

    expect($named)->toBe([])
        ->and($inserting)->toBe(['app/Domain/Tickets/TicketMessageLinks.php']);
});

it('never lets messages or conversations depend on tickets (arch spine)', function () {
    $offenders = [];

    foreach (appSources() as $path => $source) {
        if ((str_starts_with($path, 'app/Domain/Messages/') || str_starts_with($path, 'app/Domain/Conversations/'))
            && str_contains($source, 'App\\Domain\\Tickets')) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('writes ticket links through the linker only, never through the relation (R31)', function () {
    $offenders = [];

    foreach (appSources() as $path => $source) {
        if (preg_match('/->messages\(\)\s*->\s*(attach|sync|syncWithoutDetaching|toggle|detach)\(/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
