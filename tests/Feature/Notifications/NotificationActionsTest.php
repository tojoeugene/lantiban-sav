<?php

use App\Domain\Notifications\Models\Notification;

/*
 * Ouvrir et tout marquer comme lu (E05-REQ-18, Q72) : ses seules notifications.
 */

beforeEach(fn () => resetTicketNumbers());

/**
 * Notification du ticket `T` pour ce compte.
 *
 * @param  array<string, mixed>  $data  résultat de `assignmentTickets()`
 * @param  array<string, mixed>  $attributes
 */
function ticketNotification(array $data, string $user, array $attributes = []): Notification
{
    return Notification::factory()->create([
        'user_id' => $data['users'][$user]->id,
        'data' => ['ticket_id' => $data['tickets']['T']->id, 'by_user_id' => $data['users']['admin']->id],
        ...$attributes,
    ]);
}

it('marks the row read and opens the ticket, keeping the first read date (E05-REQ-18)', function () {
    $data = assignmentTickets();
    $row = ticketNotification($data, 'agent');
    $this->actingAs($data['users']['agent']);

    $this->post(route('notifications.open', $row->id))->assertStatus(302)->assertRedirect(route('tickets.show', $data['tickets']['T']));
    $first = $row->fresh()->read_at;

    $this->travel(5)->minutes();
    $this->post(route('notifications.open', $row->id))->assertRedirect(route('tickets.show', $data['tickets']['T']));

    expect($first)->not->toBeNull()
        ->and($row->fresh()->read_at->equalTo($first))->toBeTrue();
});

it('opens the conversation of a conversation notification (E05-REQ-18)', function () {
    $data = assignmentTickets();
    $conversation = $data['conversations']['C'];
    $row = ticketNotification($data, 'agent', [
        'type' => 'conversation.assigned',
        'data' => ['conversation_id' => $conversation->id, 'by_user_id' => $data['users']['supervisor']->id],
    ]);
    $this->actingAs($data['users']['agent']);

    $this->post(route('notifications.open', $row->id))->assertRedirect(route('conversations.show', $conversation));
});

it('marks read and returns to the page when access was lost before the click (E05-REQ-18)', function () {
    $data = assignmentTickets();
    $row = ticketNotification($data, 'agent');
    $data['tickets']['T']->forceFill(['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])->save();
    $this->actingAs($data['users']['agent']);

    $this->post(route('notifications.open', $row->id))->assertRedirect(route('notifications.index'));

    expect($row->fresh()->read_at)->not->toBeNull();
});

it('marks all of its own as read, and only those (E05-REQ-18)', function () {
    $data = assignmentTickets();
    $unread = [ticketNotification($data, 'fanja'), ticketNotification($data, 'fanja'), ticketNotification($data, 'fanja')];
    $old = ticketNotification($data, 'fanja', ['read_at' => now()->subDay()]);
    ticketNotification($data, 'agent');
    ticketNotification($data, 'agent');
    $before = $old->fresh()->read_at;
    $this->actingAs($data['users']['fanja']);

    $this->from(route('notifications.index'))->post(route('notifications.read_all'))->assertRedirect(route('notifications.index'));

    expect(Notification::query()->where('user_id', $data['users']['fanja']->id)->whereNull('read_at')->count())->toBe(0)
        ->and(Notification::query()->where('user_id', $data['users']['agent']->id)->whereNull('read_at')->count())->toBe(2)
        ->and($old->fresh()->read_at->equalTo($before))->toBeTrue()
        ->and($unread[0]->fresh()->read_at)->not->toBeNull();
});

it("answers 404 for someone else's notification and for an unknown one (E05-REQ-18)", function (string $actor, ?string $id) {
    $data = assignmentTickets();
    $row = ticketNotification($data, 'fanja');
    $this->actingAs($data['users'][$actor]);

    $this->post('/notifications/'.($id ?? $row->id).'/ouvrir')->assertNotFound();

    expect($row->fresh()->read_at)->toBeNull();
})->with([
    'another agent' => ['agent', null],
    'the administrator' => ['admin', null],
    'an unknown id' => ['fanja', '999999'],
    'not a number' => ['fanja', 'abc'],
]);

it('never marks anything as read on a GET (Q72)', function () {
    $data = assignmentTickets();
    ticketNotification($data, 'agent');
    $this->actingAs($data['users']['agent']);

    inertiaGet(route('notifications.index'))->assertOk();
    reloadBell(route('dashboard'), 'Dashboard')->assertOk();

    expect(Notification::query()->whereNull('read_at')->count())->toBe(1);
});

it('sends a guest and a deactivated account to the login page on the four routes (E05-REQ-18)', function (string $actor) {
    $data = assignmentTickets();
    $row = ticketNotification($data, 'agent');

    foreach ([
        fn () => $this->get(route('notifications.index')),
        fn () => $this->post(route('notifications.open', $row->id)),
        fn () => $this->post(route('notifications.read_all')),
        fn () => reloadBell(route('notifications.index'), 'notifications/Index'),
    ] as $request) {
        if ($actor === 'deactivated') {
            $hery = $data['users']['agent'];
            $hery->forceFill(['is_active' => false])->save();
            $this->actingAs($hery);
        }

        $request()->assertRedirect(route('login'));
        $this->assertGuest();
    }

    expect($row->fresh()->read_at)->toBeNull();
})->with(['guest', 'deactivated']);
