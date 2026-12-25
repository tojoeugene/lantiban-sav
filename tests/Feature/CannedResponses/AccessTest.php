<?php

use App\Domain\CannedResponses\Models\CannedResponse;

/*
 * Droit de gérer les réponses prédéfinies (R17, E05-REQ-44) : permission (403),
 * puis élément (404), puis saisie. Un refus n'écrit rien.
 */

beforeEach(function () {
    $this->data = conversationPerimeter();
});

it('lets only who can manage canned responses use the four routes (E05-REQ-44)', function (string $role, int $status) {
    $author = $this->data['users']['admin'];
    $response = makeCannedResponse($author, 'Accueil', 'Bonjour.');
    $other = makeCannedResponse($author, 'Retard', 'En retard.');
    $this->actingAs($this->data['users'][$role]);
    $allowed = $status === 302;

    $this->get(route('admin.canned-responses.index'))->assertStatus($allowed ? 200 : 403);
    $this->post(route('admin.canned-responses.store'), ['title' => 'Zone', 'content' => 'Nos zones.'])->assertStatus($status);
    $this->put(route('admin.canned-responses.update', $response->id), ['title' => 'Bienvenue', 'content' => 'Bienvenue.'])->assertStatus($status);
    $this->delete(route('admin.canned-responses.destroy', $other->id))->assertStatus($status);

    // Même avec une saisie invalide ou une réponse inconnue : la permission d'abord.
    $this->post(route('admin.canned-responses.store'), ['title' => '', 'content' => ''])->assertStatus($status);
    $this->put(route('admin.canned-responses.update', 999999), ['title' => '', 'content' => ''])->assertStatus($allowed ? 404 : 403);
    $this->delete(route('admin.canned-responses.destroy', 999999))->assertStatus($allowed ? 404 : 403);

    expect(CannedResponse::query()->orderBy('id')->pluck('title')->all())
        ->toBe($allowed ? ['Bienvenue', 'Zone'] : ['Accueil', 'Retard']);
})->with('canned response manage roles');
