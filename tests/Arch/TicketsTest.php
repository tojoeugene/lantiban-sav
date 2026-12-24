<?php

use App\Domain\Realtime\BroadcastRealtimeEvents;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Events\TicketMessagesAdded;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Domain\Tickets\Events\TicketUpdated;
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

it('dispatches TicketUpdated and TicketStatusChanged after commit, with ids and values only, and does not broadcast them (Q53 §6, Q57 §8)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);
    $parameters = fn (string $class): array => array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getName(),
        (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [],
    );

    foreach ([TicketUpdated::class, TicketStatusChanged::class] as $event) {
        expect(class_implements($event))->toContain(ShouldDispatchAfterCommit::class)
            ->and(array_keys($listened))->not->toContain($event);
    }

    expect($parameters(TicketUpdated::class))->toBe(['ticketId', 'fields'])
        ->and($parameters(TicketStatusChanged::class))->toBe(['ticketId', 'from', 'to', 'byUserId']);
});

it('calculates "overdue" only in Ticket::overdue(), never stored nor compared elsewhere (AD-15)', function () {
    $migrations = [];
    foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $file) {
        if (str_contains((string) file_get_contents($file), 'overdue')) {
            $migrations[] = basename($file);
        }
    }

    $comparers = array_keys(array_filter(
        appSources(),
        fn (string $source): bool => preg_match('/due_at[\'"]?\s*,\s*[\'"]</', $source) === 1 || preg_match('/due_at\s*</', $source) === 1,
    ));

    expect($migrations)->toBe([])
        ->and($comparers)->toBe(['app/Domain/Tickets/Models/Ticket.php']);
});

it('keeps ticket edits behind permission and perimeter policies, without role names (INV-1)', function () {
    $policy = (string) file_get_contents(dirname(__DIR__, 2).'/app/Policies/TicketPolicy.php');

    expect($policy)->toContain('Permission::TicketsUpdate')
        ->and($policy)->toContain('Permission::TicketsChangeStatus')
        ->and($policy)->toContain('visibleTo(')
        ->and($policy)->not->toContain('RoleName');
});

it('builds the ticket list from permissions and perimeter, without role names (INV-1)', function (string $file) {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/app/'.$file))->not->toContain('RoleName');
})->with([
    'Domain/Tickets/Queries/ListTickets.php',
    'Domain/Tickets/Queries/TicketListFilters.php',
    'Http/Requests/Tickets/TicketListRequest.php',
]);

it('uses the widened message scope only for files and the ticket detail (INV-1, Q60)', function () {
    $callers = [];

    foreach (appSources() as $path => $source) {
        // Sans les commentaires : ils nomment les portées sans les appeler.
        $code = implode('', array_map(
            fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text,
            PhpToken::tokenize($source),
        ));

        // Fermé par défaut : tout `visibleTo` qui ne part pas directement d'une
        // conversation, d'un ticket ou d'une pièce jointe compte comme un message.
        $calls = preg_match_all('/(?:->|::)\s*visibleTo\b|[\'"]visibleTo[\'"]/', $code);
        $others = preg_match_all('/\b(?:Conversation|Ticket|Attachment)::query\(\)\s*->\s*visibleTo\(/', $code);

        if ($calls > $others) {
            $callers[] = $path;
        }
    }

    sort($callers);

    expect($callers)->toBe([
        'app/Domain/Messages/Models/Attachment.php',
        'app/Domain/Tickets/Queries/LinkedMessages.php',
    ]);
});

it('selects the widened scope from the ticket detail only through LinkedMessages (INV-1, Q60)', function () {
    $callers = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => str_contains($source, 'LinkedMessageAccess')
            && ! str_starts_with($path, 'app/Domain/Messages/Contracts/'),
        ARRAY_FILTER_USE_BOTH,
    ));

    sort($callers);

    expect($callers)->toBe([
        'app/Domain/Messages/Models/Message.php',
        'app/Domain/Tickets/Queries/VisibleTicketMessages.php',
        'app/Providers/AppServiceProvider.php',
    ]);
});
