<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use Database\Factories\TicketFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * Rechargements partiels du temps réel (E05-REQ-23, E05-REQ-24, Q73) : ce que
 * les contrôleurs répondent aux demandes du navigateur.
 */

beforeEach(fn () => resetTicketNumbers());

/**
 * @param  list<string>  $only
 */
function partialReload(string $url, string $component, array $only): TestResponse
{
    return test()->get($url, [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => implode(',', $only),
    ]);
}

it('reloads the list with its view, filters and page, without the menus of the page', function () {
    $data = assignmentTickets();
    $support = $data['teams']['Support'];
    TicketFactory::new()->count(51)->inTeam($support)->createdBy($data['users']['admin'])->create();
    $this->actingAs($data['users']['admin']);

    $response = partialReload(route('tickets.index', ['vue' => 'tous', 'equipe' => $support->id, 'page' => 2]), 'tickets/Index', ['tickets', 'navigation'])
        ->assertOk();

    $props = $response->json('props');
    expect($props['tickets']['pagination']['currentPage'])->toBe(2)
        ->and($response->json('url'))->toContain('vue=tous', "equipe={$support->id}", 'page=2')
        ->and(array_keys($props))->toContain('tickets', 'navigation')
        ->and(array_keys($props))->not->toContain('filters', 'filterOptions', 'teamOptions', 'customerOptions', 'realtime');
});

it('goes to the last existing page when the current one is emptied live', function () {
    $data = assignmentTickets();
    $tickets = TicketFactory::new()->count(51)->inTeam($data['teams']['Support'])->createdBy($data['users']['admin'])
        ->state(['priority' => TicketPriority::Urgent])->create();
    $this->actingAs($data['users']['admin']);
    $url = route('tickets.index', ['vue' => 'tous', 'priorite' => 'urgent', 'page' => 2]);
    partialReload($url, 'tickets/Index', ['tickets', 'navigation'])->assertOk();

    // La dernière ligne de la page sort du filtre pendant qu'elle est affichée.
    $tickets->first()->update(['priority' => TicketPriority::Normal]);

    partialReload($url, 'tickets/Index', ['tickets', 'navigation'])
        ->assertStatus(302)
        ->assertRedirect(route('tickets.index', ['vue' => 'tous', 'priorite' => 'urgent']));
});

it('reads no list and redirects nowhere for the customer search alone', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['admin']);
    DB::enableQueryLog();

    partialReload(route('tickets.index', ['vue' => 'tous', 'page' => 9]), 'tickets/Index', ['customerOptions'])->assertOk();

    expect(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'from "tickets"')))->toBe([]);
    DB::disableQueryLog();
});

it('returns the current state of an open ticket, only the requested props, then 404 once out of reach', function () {
    $data = assignmentTickets();
    ['admin' => $admin, 'fanja' => $fanja, 'lova' => $lova] = $data['users'];
    $ticket = $data['tickets']['F'];
    $only = ['ticket', 'linkedMessages', 'comments', 'history', 'can', 'navigation'];
    $this->actingAs($admin);
    $this->put(route('tickets.status.update', $ticket), ['status' => TicketStatus::Pending->value])->assertRedirect();

    $this->actingAs($fanja);
    $props = partialReload(route('tickets.show', $ticket), 'tickets/Show', $only)->assertOk()->json('props');

    expect($props['ticket']['status'])->toBe('pending')
        ->and(array_keys($props))->toContain(...$only)
        ->and(array_keys($props))->not->toContain('assignmentTeams', 'customerOptions', 'realtime');

    $this->actingAs($admin);
    putTicketAssignment($ticket, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $lova->id])->assertRedirect();

    $this->actingAs($fanja);
    partialReload(route('tickets.show', $ticket), 'tickets/Show', $only)->assertNotFound();
});

it('reloads the tickets of the open conversation without reading it, then 404 once out of reach', function () {
    $data = assignmentTickets();
    ['admin' => $admin, 'fanja' => $fanja] = $data['users'];
    $c = $data['conversations']['C'];
    Conversation::query()->whereKey($c->id)->update(['unread_count' => 3]);
    $only = ['conversationTickets', 'thread', 'navigation'];
    $this->actingAs($fanja);

    $props = partialReload(route('conversations.show', $c), 'conversations/Index', $only)->assertOk()->json('props');

    expect(array_keys($props))->toContain(...$only)
        ->and(array_keys($props))->not->toContain('conversations', 'conversation', 'teamOptions', 'assignmentTeams')
        ->and($c->fresh()->unread_count)->toBe(3);

    $this->actingAs($admin);
    putAssignment($c, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])->assertRedirect();

    $this->actingAs($fanja);
    partialReload(route('conversations.show', $c), 'conversations/Index', $only)->assertNotFound();
});

it('answers a live reload after a lost permission with the existing refusal page', function () {
    $data = assignmentTickets();
    $fanja = $data['users']['fanja'];
    $c = $data['conversations']['C'];
    $fanja->forceFill(['role_id' => Role::idFor(RoleName::Intervenant)])->save();
    $this->actingAs($fanja->fresh());

    partialReload(route('conversations.show', $c), 'conversations/Index', ['thread', 'navigation'])
        ->assertForbidden()
        ->assertJsonPath('component', 'errors/Forbidden');
});
