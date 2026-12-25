<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tags\Models\Tag;
use Database\Factories\CustomerFactory;
use Database\Factories\TelegramParticipantFactory;

/*
 * Droits sur les tags (R17, Q15, Q66) : gérer, appliquer, et périmètre des
 * conversations et des tickets. Permission (403), puis élément (404), puis
 * saisie : un refus n'écrit rien.
 */

beforeEach(function () {
    $this->data = ticketConversation();
});

it('lets only who can manage tags use the administration routes (E05-REQ-39)', function (string $role, int $status) {
    $tag = makeTag('retour');
    $other = makeTag('appel');
    $this->actingAs($this->data['users'][$role]);
    $allowed = $status === 302;

    $this->get(route('admin.tags.index'))->assertStatus($allowed ? 200 : 403);
    $this->post(route('admin.tags.store'), ['name' => 'livraison'])->assertStatus($status);
    $this->put(route('admin.tags.update', $tag->id), ['name' => 'échange'])->assertStatus($status);
    $this->delete(route('admin.tags.destroy', $other->id))->assertStatus($status);

    // Même avec une saisie invalide ou un tag inconnu : la permission d'abord.
    $this->post(route('admin.tags.store'), ['name' => ''])->assertStatus($status);
    $this->put(route('admin.tags.update', 999999), ['name' => ''])->assertStatus($allowed ? 404 : 403);
    $this->delete(route('admin.tags.destroy', 999999))->assertStatus($allowed ? 404 : 403);

    expect(Tag::query()->orderBy('id')->pluck('name')->all())
        ->toBe($allowed ? ['échange', 'livraison'] : ['retour', 'appel']);
})->with('tag manage roles');

it('lets only who can apply tags add and remove them, on the four kinds (E05-REQ-39)', function (string $role, int $status) {
    $elements = [
        'conversations' => $this->data['conversations']['G']->id,
        'tickets' => createEditableTicket($this->data)->id,
        'clients' => CustomerFactory::new()->create()->id,
        'participants' => TelegramParticipantFactory::new()->create()->id,
    ];
    $tag = makeTag('livraison');
    $this->actingAs($this->data['users'][$role]);
    $lines = ActivityLog::query()->count();

    foreach ($elements as $element => $id) {
        addTag($element, $id, $tag->id)->assertStatus($status);
    }

    expect(tagLinks())->toHaveCount($status === 302 ? 4 : 0);

    foreach ($elements as $element => $id) {
        removeTag($element, $id, $tag->id)->assertStatus($status);
        // La permission d'abord : ni l'élément inconnu ni la saisie ne sont regardés.
        addTag($element, 999999, 'abc')->assertStatus($status === 302 ? 404 : 403);
    }

    expect(tagLinks())->toBe([])
        ->and(ActivityLog::query()->count())->toBe($lines + ($status === 302 ? 8 : 0));
})->with('tag apply roles');

it('answers 404 outside the perimeter and for unknown elements, writing nothing (E05-REQ-39)', function () {
    $ticket = createEditableTicket($this->data, ['team' => $this->data['teams']['Logistique'], 'by' => $this->data['users']['mamy']]);
    $conversation = $this->data['conversations']['L'];
    $tag = makeTag('livraison');

    // Un tag déjà posé par l'administrateur, que l'agent ne peut pas retirer.
    $this->actingAs($this->data['users']['admin']);
    addTag('conversations', $conversation->id, $tag->id)->assertSessionHasNoErrors();
    addTag('tickets', $ticket->id, $tag->id)->assertSessionHasNoErrors();
    $links = tagLinks();
    $lines = ActivityLog::query()->count();
    $this->actingAs($this->data['users']['agent']);

    foreach (['conversations' => $conversation->id, 'tickets' => $ticket->id, 'clients' => 999999, 'participants' => 999999] as $element => $id) {
        addTag($element, $id, $tag->id)->assertNotFound();
        addTag($element, $id, 'abc')->assertNotFound();
        removeTag($element, $id, $tag->id)->assertNotFound();
    }

    expect(tagLinks())->toBe($links)
        ->and(ActivityLog::query()->count())->toBe($lines);
});
