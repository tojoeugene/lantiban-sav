<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/*
 * Tags choisis à la création d'un ticket (F09, F13, Q66, Q76), avec et sans
 * conversation.
 */

beforeEach(function () {
    resetTicketNumbers();
    $this->data = ticketConversation();
    $this->actingAs($this->data['users']['agent']);
    $this->delivery = makeTag('livraison');
    $this->appel = makeTag('Appel');

    // Création comme le dialogue « Nouveau ticket », depuis la liste ou depuis des messages.
    $this->create = fn (string $from, array $overrides = []) => $from === 'conversation'
        ? storeConversationTicket($this->data, $this->data['conversations']['G'], $overrides)
        : $this->post(route('tickets.store'), [
            'title' => 'Compte pub suspendu',
            'team_id' => $this->data['teams']['Support']->id,
            ...$overrides,
        ]);
});

it('applies the chosen tags in the creation, after ticket.assigned and in name order (E05-REQ-38)', function (string $from) {
    ($this->create)($from, ['tag_ids' => [$this->delivery->id, (string) $this->appel->id, $this->delivery->id]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $ticket = Ticket::query()->sole();
    $logs = ActivityLog::query()->where('subject_type', 'ticket')->orderBy('id')->get();

    expect(tagLinks())->toBe([
        "{$this->delivery->id}:ticket:{$ticket->id}",
        "{$this->appel->id}:ticket:{$ticket->id}",
    ])
        ->and($logs->pluck('action')->all())->toBe(['ticket.created', 'ticket.assigned', 'ticket.tag_added', 'ticket.tag_added'])
        ->and($logs->slice(2)->map(fn (ActivityLog $log): string => $log->details['name'])->values()->all())->toBe(['Appel', 'livraison'])
        // Les détails de la création et de l'affectation ne changent pas (Q55).
        ->and($logs[0]->details === null ? [] : array_keys($logs[0]->details))->toBe($from === 'conversation' ? ['message_ids'] : [])
        ->and(array_keys($logs[1]->details))->toEqualCanonicalizing(['team_id', 'user_id']);
})->with(['list', 'conversation']);

it('creates a ticket without tags when none is chosen (E05-REQ-38)', function (mixed $tagIds) {
    ($this->create)('list', ['tag_ids' => $tagIds])->assertSessionHasNoErrors();

    expect(Ticket::query()->count())->toBe(1)
        ->and(tagLinks())->toBe([]);
})->with(['empty list' => [[]], 'null' => [null]]);

it('creates no ticket, uses no number and applies no tag when the creation is refused (E05-REQ-38)', function (string $from, array $overrides, string $field, string $message) {
    $overrides['tag_ids'] ??= [$this->delivery->id];

    ($this->create)($from, $overrides)->assertStatus(302)->assertSessionHasErrors([$field => $message]);

    expect(Ticket::query()->count())->toBe(0)
        ->and(tagLinks())->toBe([])
        ->and(ActivityLog::query()->count())->toBe(0);

    ($this->create)($from)->assertSessionHasNoErrors();
    expect(Ticket::query()->sole()->ticket_number)->toBe('SAV-000001');
})->with(['list', 'conversation'])->with([
    'empty title' => [['title' => ''], 'title', 'Saisissez un titre.'],
    'one unknown tag' => [['tag_ids' => [999999]], 'tag_ids', 'Choisissez un tag de la liste.'],
    'malformed tag' => [['tag_ids' => ['abc']], 'tag_ids', 'Choisissez un tag de la liste.'],
    'not a list' => [['tag_ids' => '1'], 'tag_ids', 'Choisissez un tag de la liste.'],
    'nested list' => [['tag_ids' => [[1]]], 'tag_ids', 'Choisissez un tag de la liste.'],
]);

it('refuses the whole creation for a tag deleted after the validation (Q76)', function () {
    $deleted = false;
    DB::listen(function ($query) use (&$deleted): void {
        if (! $deleted && str_contains($query->sql, 'count(*)') && str_contains($query->sql, '"tags"')) {
            $deleted = true;
            DB::table('tags')->where('id', $this->delivery->id)->delete();
        }
    });

    ($this->create)('list', ['tag_ids' => [$this->delivery->id, $this->appel->id]])
        ->assertStatus(302)
        ->assertSessionHasErrors(['tag_ids' => 'Choisissez un tag de la liste.']);

    expect($deleted)->toBeTrue()
        ->and(Ticket::query()->count())->toBe(0)
        ->and(tagLinks())->toBe([])
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('answers 403 for a creation with tags by who may create tickets but not apply tags (E05-REQ-39)', function (string $from) {
    Gate::define('tags.apply', fn (): bool => false);

    ($this->create)($from, ['tag_ids' => [$this->delivery->id]])->assertForbidden();
    ($this->create)($from, ['title' => '', 'tag_ids' => [999999]])->assertForbidden();
    expect(Ticket::query()->count())->toBe(0);

    ($this->create)($from, ['tag_ids' => []])->assertSessionHasNoErrors();
    expect(Ticket::query()->count())->toBe(1);
})->with(['list', 'conversation']);

it('answers 404 before looking at the tags for a conversation outside the perimeter (E05-REQ-39)', function () {
    Gate::define('tags.apply', fn (): bool => false);

    storeConversationTicket($this->data, $this->data['conversations']['L'], ['tag_ids' => [$this->delivery->id]])
        ->assertNotFound();
});
