<?php

use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\CustomerFactory;
use Illuminate\Support\Facades\Date;

beforeEach(fn () => resetTicketNumbers());

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ticketPayload(array $data, array $overrides = []): array
{
    return [
        'title' => 'Livrer 5 comptes pub',
        'team_id' => $data['teams']['Support']->id,
        'assigned_user_id' => $data['users']['agent']->id,
        'due_at' => '2026-12-25',
        ...$overrides,
    ];
}

it('creates a numbered ticket without conversation and shows it (E04-REQ-14)', function () {
    $data = ticketPerimeter();
    $supervisor = $data['users']['supervisor'];
    $this->actingAs($supervisor);

    $response = $this->post(route('tickets.store'), ticketPayload($data));

    $ticket = Ticket::query()->sole();
    $response->assertRedirect(route('tickets.show', $ticket))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ticket SAV-000001 créé.']);

    expect($ticket->ticket_number)->toBe('SAV-000001')
        ->and($ticket->conversation_id)->toBeNull()
        ->and($ticket->customer_id)->toBeNull()
        ->and($ticket->created_by)->toBe($supervisor->id)
        ->and($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->priority)->toBe(TicketPriority::Normal)
        ->and($ticket->due_at?->format('Y-m-d'))->toBe('2026-12-25')
        ->and($ticket->description)->toBeNull();

    $props = inertiaGet(route('tickets.show', $ticket))->assertOk()->json('props.ticket');
    expect($props)->toMatchArray([
        'number' => 'SAV-000001',
        'title' => 'Livrer 5 comptes pub',
        'status' => 'new',
        'priority' => 'normal',
        'dueAt' => '2026-12-25',
        'hasConversation' => false,
    ]);
});

it('stores the resolution date of a ticket created resolved and the closing date of one created closed', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);
    Date::setTestNow('2026-12-20 10:00:00');

    $this->post(route('tickets.store'), ticketPayload($data, ['status' => 'resolved']))->assertRedirect();
    $this->post(route('tickets.store'), ticketPayload($data, ['status' => 'closed']))->assertRedirect();

    [$resolved, $closed] = Ticket::query()->orderBy('id')->get()->all();
    expect($resolved->status)->toBe(TicketStatus::Resolved)
        ->and($resolved->resolved_at?->toIso8601ZuluString())->toBe('2026-12-20T10:00:00Z')
        ->and($resolved->closed_at)->toBeNull()
        ->and($closed->status)->toBe(TicketStatus::Closed)
        ->and($closed->closed_at?->toIso8601ZuluString())->toBe('2026-12-20T10:00:00Z')
        ->and($closed->resolved_at)->toBeNull();
});

it('keeps the chosen priority, customer and trimmed description', function () {
    $data = ticketPerimeter();
    $customer = CustomerFactory::new()->create(['name' => 'Boutique Analakely']);
    $this->actingAs($data['users']['agent']);

    $this->post(route('tickets.store'), ticketPayload($data, [
        'priority' => 'urgent',
        'customer_id' => $customer->id,
        'description' => "  Détail du besoin \n",
        'assigned_user_id' => null,
        'due_at' => null,
    ]))->assertRedirect();

    $ticket = Ticket::query()->sole();
    expect($ticket->priority)->toBe(TicketPriority::Urgent)
        ->and($ticket->customer_id)->toBe($customer->id)
        ->and($ticket->description)->toBe('Détail du besoin')
        ->and($ticket->due_at)->toBeNull()
        ->and($ticket->assigned_user_id)->toBeNull();
});

it('lets an agent create a ticket for any team and keeps it in their perimeter (E04-REQ-17, E04-REQ-20)', function () {
    $data = ticketPerimeter();
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    $this->post(route('tickets.store'), ticketPayload($data, [
        'team_id' => $data['teams']['Direction']->id,
        'assigned_user_id' => $data['users']['mamy']->id,
    ]))->assertRedirect();

    $ticket = Ticket::query()->sole();
    expect($ticket->team_id)->toBe($data['teams']['Direction']->id)
        ->and($ticket->assigned_user_id)->toBe($data['users']['mamy']->id);

    inertiaGet(route('tickets.show', $ticket))->assertOk();
    $ids = inertiaGet(route('tickets.index', ['vue' => 'mes-demandes']))->assertOk()->json('props.tickets.data.*.id');
    expect($ids)->toBe([$ticket->id]);
});
