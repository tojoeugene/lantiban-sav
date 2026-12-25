<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Realtime\Channels;

/*
 * Canaux partagés avec le navigateur (Q49 §1, §4) : la liste ne donne aucun
 * droit, le serveur autorise de nouveau chaque abonnement.
 */

it('shares the personal channel and the team channels of the user', function (string $actor, array $teams) {
    $data = conversationPerimeter();
    $user = $data['users'][$actor];
    $this->actingAs($user);

    $expected = array_map(fn (string $team): string => Channels::teamConversations($data['teams'][$team]->id), $teams);

    inertiaGet(route('dashboard'))->assertOk()
        ->assertJsonPath('props.realtime.user', "user.{$user->id}")
        ->assertJsonPath('props.realtime.conversations', $expected);
})->with([
    'agent' => ['agent', ['Support']],
    'supervisor' => ['supervisor', ['Support']],
    'observer' => ['observer', ['Support']],
    'admin sees every team' => ['admin', ['Support', 'Logistique']],
    'intervenant follows no list' => ['intervenant', []],
]);

it('shares the unrouted channel with the global access only', function (string $actor, ?string $channel) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    inertiaGet(route('dashboard'))->assertOk()->assertJsonPath('props.realtime.unrouted', $channel);
})->with([
    'admin' => ['admin', 'conversations.unrouted'],
    'supervisor' => ['supervisor', null],
    'agent' => ['agent', null],
    'observer' => ['observer', null],
    'intervenant' => ['intervenant', null],
]);

it('sorts the team channels by team id', function () {
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $data['teams']['Logistique']->members()->attach($agent);
    $this->actingAs($agent);

    $ids = collect([$data['teams']['Support']->id, $data['teams']['Logistique']->id])->sort()->values();

    inertiaGet(route('dashboard'))->assertOk()
        ->assertJsonPath('props.realtime.conversations', $ids->map(fn (int $id): string => Channels::teamConversations($id))->all());
});

it('shares no channel with a guest', function () {
    inertiaGet('/login')->assertOk()->assertJsonPath('props.realtime', null);
});

it('names the channel of the open conversation', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    inertiaGet(route('conversations.show', $conversation))->assertOk()
        ->assertJsonPath('props.conversationChannel', "conversation.{$conversation->id}");
});

it('does not count a live reload as an opening: the unread counter stays', function () {
    $data = conversationPerimeter();
    $free = $data['conversations']['L-free'];
    $this->actingAs($data['users']['admin']);

    inertiaGet(route('conversations.show', $free))->assertOk();
    expect($free->fresh()->unread_count)->toBe(0);

    Conversation::query()->whereKey($free->id)->update(['unread_count' => 3]);
    $response = $this->get(route('conversations.show', $free), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'thread',
    ])->assertOk();

    expect($free->fresh()->unread_count)->toBe(3)
        ->and(array_keys($response->json('props')))->toContain('thread')
        ->and(array_keys($response->json('props')))->not->toContain('conversations', 'navigation', 'conversation', 'realtime');
});

it('leaves the model of the user out of the shared props', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $props = inertiaGet(route('dashboard'))->assertOk()->json('props.realtime');

    expect(array_keys($props))->toBe(['user', 'conversations', 'unrouted', 'tickets']);
});

it('shares the ticket channels of the followed teams, intervenant included (E05-REQ-20)', function (string $actor, array $teams) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    $expected = array_map(fn (string $team): string => Channels::teamTickets($data['teams'][$team]->id), $teams);

    inertiaGet(route('dashboard'))->assertOk()->assertJsonPath('props.realtime.tickets', $expected);
})->with([
    'admin sees every team' => ['admin', ['Support', 'Logistique']],
    'supervisor' => ['supervisor', ['Support']],
    'agent' => ['agent', ['Support']],
    'observer' => ['observer', ['Support']],
    'intervenant' => ['intervenant', ['Support']],
]);

it('sorts the ticket channels by team id', function () {
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $data['teams']['Logistique']->members()->attach($agent);
    $this->actingAs($agent);

    $ids = collect([$data['teams']['Support']->id, $data['teams']['Logistique']->id])->sort()->values();

    inertiaGet(route('dashboard'))->assertOk()
        ->assertJsonPath('props.realtime.tickets', $ids->map(fn (int $id): string => Channels::teamTickets($id))->all());
});
