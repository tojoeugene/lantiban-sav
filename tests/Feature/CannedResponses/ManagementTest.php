<?php

use App\Domain\CannedResponses\Models\CannedResponse;
use App\Domain\Messages\Models\Message;
use Illuminate\Support\Facades\Queue;

/*
 * Écran `/admin/reponses` (F16, Q14, Q67, Q77) : liste, création, modification,
 * suppression et saisies refusées.
 */

beforeEach(function () {
    $this->data = conversationPerimeter();
    $this->supervisor = $this->data['users']['supervisor'];
    $this->actingAs($this->supervisor);
});

it('lists the titles and texts by title, ignoring case (E05-REQ-42)', function () {
    $zone = makeCannedResponse($this->supervisor, 'Zone de livraison', "Voici nos zones.\nBonne journée.");
    $late = makeCannedResponse($this->supervisor, 'retard', 'Nous sommes en retard.');
    $hello = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');
    $twin = makeCannedResponse($this->supervisor, 'Retard', 'Un autre texte.');

    $page = inertiaGet(route('admin.canned-responses.index'))->assertOk();

    expect($page->json('component'))->toBe('admin/CannedResponses')
        ->and($page->json('props.cannedResponses'))->toBe([
            ['id' => $hello->id, 'title' => 'Accueil', 'content' => 'Bonjour.'],
            ['id' => $late->id, 'title' => 'retard', 'content' => 'Nous sommes en retard.'],
            ['id' => $twin->id, 'title' => 'Retard', 'content' => 'Un autre texte.'],
            ['id' => $zone->id, 'title' => 'Zone de livraison', 'content' => "Voici nos zones.\nBonne journée."],
        ]);
});

it('creates a response with its multi-line text and its creator (E05-REQ-42)', function () {
    $this->post(route('admin.canned-responses.store'), [
        'title' => '  Accueil  ',
        'content' => "Bonjour,\r\n\r\nnous regardons cela.\r\n",
        'created_by' => $this->data['users']['admin']->id,
    ])
        ->assertRedirect(route('admin.canned-responses.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Réponse créée.']);

    $response = CannedResponse::query()->sole();
    expect($response->title)->toBe('Accueil')
        ->and($response->content)->toBe("Bonjour,\n\nnous regardons cela.")
        ->and($response->created_by)->toBe($this->supervisor->id)
        ->and($response->updated_by)->toBeNull();
});

it('keeps the creator of an edited response and records who edited it (E05-REQ-42)', function () {
    $response = makeCannedResponse($this->supervisor, 'Accueil');
    $admin = $this->data['users']['admin'];
    $this->actingAs($admin);

    $this->put(route('admin.canned-responses.update', $response->id), ['title' => 'Bienvenue', 'content' => "Bonjour,\r\nbienvenue."])
        ->assertRedirect(route('admin.canned-responses.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Réponse enregistrée.']);

    $saved = CannedResponse::query()->sole();
    expect($saved->title)->toBe('Bienvenue')
        ->and($saved->content)->toBe("Bonjour,\nbienvenue.")
        ->and($saved->created_by)->toBe($this->supervisor->id)
        ->and($saved->updated_by)->toBe($admin->id);
});

it('deletes a response and leaves the message already sent with its text (E05-REQ-42)', function () {
    Queue::fake();
    $response = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');
    $kept = makeCannedResponse($this->supervisor, 'Retard');
    storeReply($this->data['conversations']['S-open'], ['content' => $response->content])->assertSessionHasNoErrors();

    $this->delete(route('admin.canned-responses.destroy', $response->id))
        ->assertRedirect(route('admin.canned-responses.index'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Réponse supprimée.']);

    expect(CannedResponse::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(Message::query()->sole()->content)->toBe('Bonjour.');
});

/**
 * Création puis modification refusées avec la même saisie : message sous le
 * champ, rien d'écrit.
 *
 * @param  array<string, mixed>  $overrides
 */
function assertCannedResponseRefused(CannedResponse $existing, array $overrides, string $field, string $message): void
{
    $data = ['title' => 'Un titre', 'content' => 'Un texte.', ...$overrides];

    test()->post(route('admin.canned-responses.store'), $data)
        ->assertStatus(302)
        ->assertSessionHasErrors([$field => $message]);
    test()->put(route('admin.canned-responses.update', $existing->id), $data)
        ->assertStatus(302)
        ->assertSessionHasErrors([$field => $message]);

    expect(CannedResponse::query()->count())->toBe(1)
        ->and($existing->fresh()->only(['title', 'content', 'updated_by']))
        ->toBe(['title' => 'Accueil', 'content' => 'Bonjour.', 'updated_by' => null]);
}

dataset('unreadable inputs', [
    'missing' => [null],
    'empty' => [''],
    'blank' => ["  \n  "],
    'array' => [['livraison']],
    'NUL byte' => ["livr\0aison"],
    'invalid UTF-8' => ["livr\xFF\xFEaison"],
]);

it('refuses a blank or unreadable title (E05-REQ-43)', function (mixed $title) {
    $existing = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');

    assertCannedResponseRefused($existing, ['title' => $title], 'title', 'Saisissez un titre.');
})->with('unreadable inputs');

it('refuses a blank or unreadable text (E05-REQ-43)', function (mixed $content) {
    $existing = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');

    assertCannedResponseRefused($existing, ['content' => $content], 'content', 'Saisissez un texte.');
})->with('unreadable inputs');

it('accepts a title of 100 accented characters and refuses 101 (E05-REQ-43)', function () {
    $existing = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');
    assertCannedResponseRefused($existing, ['title' => str_repeat('é', 101)], 'title', 'Le titre ne doit pas dépasser 100 caractères.');

    $this->post(route('admin.canned-responses.store'), ['title' => str_repeat('é', 100), 'content' => 'Un texte.'])
        ->assertSessionHasNoErrors();

    expect(CannedResponse::query()->whereKeyNot($existing->id)->sole()->title)->toBe(str_repeat('é', 100));
});

it('accepts a text of 4 096 characters, a line break counting for one, and refuses 4 097 (E05-REQ-43)', function () {
    $existing = makeCannedResponse($this->supervisor, 'Accueil', 'Bonjour.');
    assertCannedResponseRefused($existing, ['content' => str_repeat('é', 4097)], 'content', 'Le texte ne doit pas dépasser 4 096 caractères.');

    $this->post(route('admin.canned-responses.store'), ['title' => 'Long', 'content' => str_repeat("é\r\n", 2047).'ab'])
        ->assertSessionHasNoErrors();

    expect(mb_strlen(CannedResponse::query()->whereKeyNot($existing->id)->sole()->content))->toBe(4096);
});

it('accepts two responses with the same title (Q77)', function () {
    makeCannedResponse($this->supervisor, 'Accueil');

    $this->post(route('admin.canned-responses.store'), ['title' => 'Accueil', 'content' => 'Un autre texte.'])
        ->assertSessionHasNoErrors();

    expect(CannedResponse::query()->where('title', 'Accueil')->count())->toBe(2);
});

it('answers 404 for an unknown response, before looking at the input', function () {
    $this->put(route('admin.canned-responses.update', 999999), ['title' => '', 'content' => ''])->assertNotFound();
    $this->delete(route('admin.canned-responses.destroy', 999999))->assertNotFound();
    $this->put('/admin/reponses/abc', ['title' => 'x', 'content' => 'y'])->assertNotFound();
    $this->delete('/admin/reponses/abc')->assertNotFound();
});
