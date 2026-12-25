<?php

use App\Broadcasting\ConversationChannel;
use App\Broadcasting\TeamConversationsChannel;
use App\Broadcasting\TeamTicketsChannel;
use App\Broadcasting\UnroutedConversationsChannel;
use App\Broadcasting\UserChannel;

/*
 * Autorisation des canaux privés (Q49 §1, E03-REQ-61, R17, INV-1) : la même
 * règle que l'ouverture de la page, par permission et périmètre.
 */

beforeEach(function () {
    useReverbBroadcaster();
});

it('authorises a conversation channel like the thread itself', function (string $actor, string $conversation, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    $response = authorizeChannel('conversation.'.$data['conversations'][$conversation]->id)->assertStatus($status);

    if ($status === 200) {
        expect($response->json('auth'))->toStartWith('test-key:');
    }
})->with([
    'admin on S-open' => ['admin', 'S-open', 200],
    'supervisor on S-open' => ['supervisor', 'S-open', 200],
    'agent on S-open' => ['agent', 'S-open', 200],
    'observer on S-open' => ['observer', 'S-open', 200],
    'intervenant on S-open' => ['intervenant', 'S-open', 403],
    'agent on L-free' => ['agent', 'L-free', 403],
    'agent on L-assigned' => ['agent', 'L-assigned', 200],
    'admin on N-none' => ['admin', 'N-none', 200],
]);

it('refuses the conversation channel to an assignee without the permission to read conversations (E04-REQ-66)', function () {
    $data = conversationPerimeter();
    $intervenant = $data['users']['intervenant'];
    $conversation = $data['conversations']['S-open'];
    $conversation->forceFill(['assigned_user_id' => $intervenant->id])->save();
    $this->actingAs($intervenant);

    authorizeChannel("conversation.{$conversation->id}")->assertForbidden();
    authorizeChannel("user.{$intervenant->id}")->assertOk();
});

it('refuses a missing conversation and a guest', function () {
    $data = conversationPerimeter();

    authorizeChannel('conversation.'.$data['conversations']['S-open']->id)->assertForbidden();

    $this->actingAs($data['users']['admin']);
    authorizeChannel('conversation.999999')->assertForbidden();
});

it('authorises a team channel for the team members and for who sees everything', function (string $actor, int $support, int $logistique) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    authorizeChannel("team.{$data['teams']['Support']->id}.conversations")->assertStatus($support);
    authorizeChannel("team.{$data['teams']['Logistique']->id}.conversations")->assertStatus($logistique);
})->with([
    'admin' => ['admin', 200, 200],
    'supervisor' => ['supervisor', 200, 403],
    'agent' => ['agent', 200, 403],
    'observer' => ['observer', 200, 403],
    'intervenant' => ['intervenant', 403, 403],
]);

it('refuses an unknown team channel', function () {
    $this->actingAs(conversationPerimeter()['users']['admin']);

    authorizeChannel('team.999999.conversations')->assertForbidden();
});

it('authorises the personal channel for its owner only', function () {
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $this->actingAs($agent);

    authorizeChannel("user.{$agent->id}")->assertOk();
    authorizeChannel("user.{$data['users']['admin']->id}")->assertForbidden();
});

it('authorises the personal channel for its owner of every role, and for nobody else (E05-REQ-19)', function (string $actor) {
    $data = conversationPerimeter();
    $user = $data['users'][$actor];
    $other = $data['users'][$actor === 'admin' ? 'agent' : 'admin'];
    $this->actingAs($user);

    authorizeChannel("user.{$user->id}")->assertOk();
    authorizeChannel("user.{$other->id}")->assertForbidden();
})->with(['admin', 'supervisor', 'agent', 'observer', 'intervenant']);

it('refuses the personal channel to a guest (E05-REQ-19)', function () {
    authorizeChannel('user.'.conversationPerimeter()['users']['agent']->id)->assertForbidden();
});

it('refuses every channel to a deactivated account, even without the web middleware', function () {
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $agent->forceFill(['is_active' => false])->save();

    expect((new UserChannel)->join($agent, $agent->id))->toBeFalse()
        ->and((new ConversationChannel)->join($agent, $data['conversations']['S-open']))->toBeFalse()
        ->and((new TeamConversationsChannel)->join($agent, $data['teams']['Support']))->toBeFalse();

    // Le middleware `web` (EnsureUserIsActive) renvoie déjà un compte désactivé à la connexion.
    $this->actingAs($agent);
    authorizeChannel("user.{$agent->id}")->assertRedirect(route('login'));
});

it('refuses a non-numeric or oversized id with 403, never an error', function (string $channel) {
    $this->actingAs(conversationPerimeter()['users']['admin']);

    authorizeChannel($channel)->assertForbidden();
})->with([
    'conversation.abc',
    'conversation.5abc',
    'conversation.-1',
    'conversation.99999999999999999999',
    'team.abc.conversations',
    'team.5abc.conversations',
    'user.abc',
    'user.5abc',
    'user.1.5',
]);

it('authorises the unrouted channel for the global access only', function (string $actor, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    authorizeChannel('conversations.unrouted')->assertStatus($status);
})->with([
    'admin' => ['admin', 200],
    'supervisor' => ['supervisor', 403],
    'agent' => ['agent', 403],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

it('refuses the unrouted channel to a guest and to a deactivated account', function () {
    $data = conversationPerimeter();

    authorizeChannel('conversations.unrouted')->assertForbidden();

    $admin = $data['users']['admin'];
    $admin->forceFill(['is_active' => false])->save();
    expect((new UnroutedConversationsChannel)->join($admin))->toBeFalse();
});

it('refuses a channel that does not exist', function () {
    $this->actingAs(conversationPerimeter()['users']['admin']);

    authorizeChannel('tickets.1')->assertForbidden();
});

it('authorises a ticket channel for the team members and for who sees everything (E05-REQ-20)', function (string $actor, int $support, int $logistique) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$actor]);

    authorizeChannel("team.{$data['teams']['Support']->id}.tickets")->assertStatus($support);
    authorizeChannel("team.{$data['teams']['Logistique']->id}.tickets")->assertStatus($logistique);
})->with([
    'admin' => ['admin', 200, 200],
    'supervisor' => ['supervisor', 200, 403],
    'agent' => ['agent', 200, 403],
    'observer' => ['observer', 200, 403],
    'intervenant' => ['intervenant', 200, 403],
]);

it('refuses the ticket channel of another team even to the requester of one of its tickets (E05-REQ-20)', function () {
    $data = assignmentTickets();
    $sophie = $data['users']['supervisor'];
    $this->actingAs($sophie);

    authorizeChannel("team.{$data['teams']['Logistique']->id}.tickets")->assertForbidden();
    authorizeChannel("user.{$sophie->id}")->assertOk();
});

it('refuses a ticket channel to a guest, a deactivated account, an unknown or a malformed id (E05-REQ-20)', function () {
    $data = conversationPerimeter();
    $support = $data['teams']['Support'];
    $admin = $data['users']['admin'];

    authorizeChannel("team.{$support->id}.tickets")->assertForbidden();

    $this->actingAs($admin);
    foreach (['999999', 'abc', '5abc', '-1', '99999999999999999999'] as $id) {
        authorizeChannel("team.{$id}.tickets")->assertForbidden();
    }

    $admin->forceFill(['is_active' => false])->save();
    expect((new TeamTicketsChannel)->join($admin, (string) $support->id))->toBeFalse();
});

it('refuses every conversation channel to the intervenant (E05-REQ-20)', function () {
    $data = assignmentTickets();
    $this->actingAs($data['users']['intervenant']);

    authorizeChannel('conversation.'.$data['conversations']['C']->id)->assertForbidden();
    authorizeChannel("team.{$data['teams']['Support']->id}.conversations")->assertForbidden();
    authorizeChannel('conversations.unrouted')->assertForbidden();
});
