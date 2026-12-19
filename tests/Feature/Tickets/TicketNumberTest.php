<?php

use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\TicketNumbers;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => resetTicketNumbers());

/**
 * @return array<string, mixed>
 */
function numberedTicket(array $data): array
{
    return ['title' => 'Ticket', 'team_id' => $data['teams']['Support']->id];
}

it('numbers tickets SAV-000001 then SAV-000002, and TST-000003 after a prefix change (E04-REQ-16)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $this->post(route('tickets.store'), numberedTicket($data));
    $this->post(route('tickets.store'), numberedTicket($data));
    config(['sav.ticket_number_prefix' => 'TST']);
    $this->post(route('tickets.store'), numberedTicket($data));

    expect(Ticket::query()->orderBy('id')->pluck('ticket_number')->all())
        ->toBe(['SAV-000001', 'SAV-000002', 'TST-000003']);
});

it('keeps every digit past 999 999', function () {
    DB::select("select setval('ticket_number_seq', 999999, false)");

    expect(app(TicketNumbers::class)->next())->toBe('SAV-999999')
        ->and(app(TicketNumbers::class)->next())->toBe('SAV-1000000');
});

it('falls back to SAV when the configured prefix is blank', function () {
    $config = require base_path('config/sav.php');

    expect($config['ticket_number_prefix'])->toBe('SAV');
});

it('never reuses a number taken by a rolled back transaction and never blocks (E04-REQ-16)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    config(['database.connections.pgsql_concurrent' => config('database.connections.pgsql')]);
    $other = DB::connection('pgsql_concurrent');

    try {
        $other->beginTransaction();
        $taken = app(TicketNumbers::class)->next($other);

        $this->post(route('tickets.store'), numberedTicket($data))->assertRedirect();

        $other->rollBack();
        $this->post(route('tickets.store'), numberedTicket($data))->assertRedirect();
    } finally {
        if ($other->transactionLevel() > 0) {
            $other->rollBack();
        }
        DB::purge('pgsql_concurrent');
    }

    expect($taken)->toBe('SAV-000001')
        ->and(Ticket::query()->orderBy('id')->pluck('ticket_number')->all())->toBe(['SAV-000002', 'SAV-000003']);
});

it('guarantees a unique ticket number in the database (E04-REQ-16)', function () {
    $indexes = DB::select("select indexdef from pg_indexes where tablename = 'tickets' and indexdef ilike '%unique%'");

    expect(collect($indexes)->contains(fn ($row): bool => str_contains($row->indexdef, '(ticket_number)')))->toBeTrue();
});

it('keeps only a 1 to 16 character upper-case prefix, falling back to SAV otherwise', function (string $env, string $expected) {
    // env() reads $_ENV and $_SERVER before putenv(); in CI the .env copied from
    // .env.example already defines the variable there, so set all three sources.
    $previous = ['getenv' => getenv('TICKET_NUMBER_PREFIX'), 'env' => $_ENV['TICKET_NUMBER_PREFIX'] ?? null, 'server' => $_SERVER['TICKET_NUMBER_PREFIX'] ?? null];
    putenv('TICKET_NUMBER_PREFIX='.$env);
    $_ENV['TICKET_NUMBER_PREFIX'] = $env;
    $_SERVER['TICKET_NUMBER_PREFIX'] = $env;

    try {
        $config = require base_path('config/sav.php');
    } finally {
        $previous['getenv'] === false ? putenv('TICKET_NUMBER_PREFIX') : putenv('TICKET_NUMBER_PREFIX='.$previous['getenv']);

        foreach (['env' => &$_ENV, 'server' => &$_SERVER] as $key => &$bag) {
            $previous[$key] === null ? $bag = array_diff_key($bag, ['TICKET_NUMBER_PREFIX' => true]) : $bag['TICKET_NUMBER_PREFIX'] = $previous[$key];
        }
        unset($bag);
    }

    expect($config['ticket_number_prefix'])->toBe($expected);
})->with([
    'valid' => ['TST', 'TST'],
    'valid with digits, padded' => [' SAV2 ', 'SAV2'],
    'sixteen characters' => [str_repeat('A', 16), str_repeat('A', 16)],
    'seventeen characters' => [str_repeat('A', 17), 'SAV'],
    'lower case' => ['sav', 'SAV'],
    'with a dash' => ['SAV-X', 'SAV'],
    'blank' => ['', 'SAV'],
]);
