<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Str;

beforeEach(fn () => resetTicketNumbers());

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validTicket(array $data, array $overrides = []): array
{
    return ['title' => 'Livrer 5 comptes pub', 'team_id' => $data['teams']['Support']->id, ...$overrides];
}

it('refuses an invalid ticket with the French message under the field and writes nothing (E04-REQ-15)', function (array $override, string $field, string $message) {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $this->from(route('tickets.index'))
        ->post(route('tickets.store'), validTicket($data, $override))
        ->assertRedirect(route('tickets.index'))
        ->assertSessionHasErrors([$field => $message]);

    expect(Ticket::query()->count())->toBe(0)
        ->and(TicketAssignment::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);

    // La suite des numéros n'a pas bougé.
    $this->post(route('tickets.store'), validTicket($data))->assertRedirect();
    expect(Ticket::query()->sole()->ticket_number)->toBe('SAV-000001');
})->with([
    'empty title' => [['title' => ''], 'title', 'Saisissez un titre.'],
    'blank title' => [['title' => '   '], 'title', 'Saisissez un titre.'],
    'title too long' => [['title' => str_repeat('a', 201)], 'title', 'Le titre ne doit pas dépasser 200 caractères.'],
    'no team' => [['team_id' => null], 'team_id', 'Choisissez une équipe.'],
    'unknown team' => [['team_id' => 999999], 'team_id', 'Choisissez une équipe.'],
    'unknown priority' => [['priority' => 'critique'], 'priority', 'Choisissez une priorité de la liste.'],
    'unknown status' => [['status' => 'x'], 'status', 'Choisissez un statut de la liste.'],
    'impossible date' => [['due_at' => '2026-02-30'], 'due_at', 'Saisissez une date valide.'],
    'year zero' => [['due_at' => '0000-01-01'], 'due_at', 'Saisissez une date valide.'],
    'date with a time' => [['due_at' => '2026-12-25 10:00'], 'due_at', 'Saisissez une date valide.'],
    'description too long' => [['description' => str_repeat('a', 10001)], 'description', 'La description ne doit pas dépasser 10 000 caractères.'],
    'unknown customer' => [['customer_id' => 999999], 'customer_id', 'Choisissez un client de la liste.'],
]);

it('accepts the limits: a 200 character title and a 10 000 character description', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $this->post(route('tickets.store'), validTicket($data, ['title' => Str::repeat('é', 200), 'description' => Str::repeat('a', 10000)]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(Ticket::query()->count())->toBe(1);
});

it('stores an empty description as empty', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $this->post(route('tickets.store'), validTicket($data, ['description' => '   ']))->assertRedirect();

    expect(Ticket::query()->sole()->description)->toBeNull();
});
