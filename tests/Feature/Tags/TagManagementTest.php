<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tags\Models\Tag;
use Database\Factories\CustomerFactory;
use Illuminate\Support\Facades\DB;

/*
 * Écran `/admin/tags` (F13, Q15, Q66, Q76) : liste, création, renommage,
 * suppression et noms refusés.
 */

beforeEach(function () {
    $this->data = ticketPerimeter();
    $this->actingAs($this->data['users']['supervisor']);
});

it('lists the tags by name, ignoring case, with their uses across the whole company (E05-REQ-36)', function () {
    $ticket = createEditableTicket($this->data);
    $outside = createEditableTicket($this->data, ['team' => $this->data['teams']['Logistique'], 'by' => $this->data['users']['mamy']]);
    $customer = CustomerFactory::new()->create();

    $zone = makeTag('Zone');
    $appel = makeTag('appel');
    $exchange = makeTag('échange');
    $delivery = makeTag('Livraison');

    addTag('tickets', $ticket->id, $delivery->id)->assertSessionHasNoErrors();
    addTag('clients', $customer->id, $delivery->id)->assertSessionHasNoErrors();
    $this->actingAs($this->data['users']['admin']);
    addTag('tickets', $outside->id, $delivery->id)->assertSessionHasNoErrors();
    addTag('tickets', $outside->id, $appel->id)->assertSessionHasNoErrors();
    $this->actingAs($this->data['users']['supervisor']);

    $page = inertiaGet(route('admin.tags.index'))->assertOk();

    expect($page->json('component'))->toBe('admin/Tags')
        ->and($page->json('props.tags'))->toBe([
            ['id' => $appel->id, 'name' => 'appel', 'uses' => 1],
            ['id' => $exchange->id, 'name' => 'échange', 'uses' => 0],
            ['id' => $delivery->id, 'name' => 'Livraison', 'uses' => 3],
            ['id' => $zone->id, 'name' => 'Zone', 'uses' => 0],
        ]);
});

it('creates a tag with its name trimmed and no colour (E05-REQ-36)', function () {
    $this->post(route('admin.tags.store'), ['name' => '  livraison  ', 'color' => '#ff0000'])
        ->assertRedirect(route('admin.tags.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Tag créé.']);

    $tag = Tag::query()->sole();
    expect($tag->name)->toBe('livraison')
        ->and($tag->getAttribute('color'))->toBeNull();
});

it('renames a tag to its own name in another case, and shows the new name on every element (E05-REQ-36)', function () {
    $ticket = createEditableTicket($this->data);
    $customer = CustomerFactory::new()->create();
    $tag = makeTag('Livraison');
    addTag('tickets', $ticket->id, $tag->id);
    addTag('clients', $customer->id, $tag->id);

    $this->put(route('admin.tags.update', $tag->id), ['name' => 'livraison'])
        ->assertRedirect(route('admin.tags.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Tag enregistré.']);

    $expected = [['id' => $tag->id, 'name' => 'livraison']];
    expect(Tag::query()->sole()->name)->toBe('livraison')
        ->and(inertiaGet(route('tickets.show', $ticket))->json('props.tags'))->toBe($expected)
        ->and(inertiaGet(route('customers.show', $customer))->json('props.tags'))->toBe($expected);
});

it('deletes a tag and its links, keeps the elements and the history lines, and writes no line (E05-REQ-36)', function () {
    $tickets = [createEditableTicket($this->data), createEditableTicket($this->data)];
    $customer = CustomerFactory::new()->create();
    $tag = makeTag('livraison');
    $kept = makeTag('retour');

    foreach ($tickets as $ticket) {
        addTag('tickets', $ticket->id, $tag->id);
    }
    addTag('clients', $customer->id, $tag->id);
    addTag('clients', $customer->id, $kept->id);
    $lines = ActivityLog::query()->count();

    $this->delete(route('admin.tags.destroy', $tag->id))
        ->assertRedirect(route('admin.tags.index'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Tag supprimé.']);

    expect(Tag::query()->pluck('name')->all())->toBe(['retour'])
        ->and(tagLinks())->toBe(["{$kept->id}:customer:{$customer->id}"])
        ->and(ActivityLog::query()->count())->toBe($lines)
        ->and($customer->fresh())->not->toBeNull();

    foreach ($tickets as $ticket) {
        expect($ticket->fresh())->not->toBeNull();
        $sentences = array_column(inertiaGet(route('tickets.show', $ticket))->json('props.history'), 'sentence');
        expect($sentences)->toContain('a ajouté le tag « livraison »');
    }
});

it('refuses an empty or unreadable name, on creation and on renaming (E05-REQ-37)', function (mixed $name) {
    $tag = makeTag('retour');

    $this->post(route('admin.tags.store'), ['name' => $name])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Saisissez un nom.']);
    $this->put(route('admin.tags.update', $tag->id), ['name' => $name])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Saisissez un nom.']);

    expect(Tag::query()->pluck('name')->all())->toBe(['retour']);
})->with([
    'missing' => [null],
    'empty' => [''],
    'blank' => ['   '],
    'array' => [['livraison']],
    'NUL byte' => ["livr\0aison"],
    'invalid UTF-8' => ["livr\xFF\xFEaison"],
]);

it('accepts 50 accented characters and refuses 51 (E05-REQ-37)', function () {
    $this->post(route('admin.tags.store'), ['name' => str_repeat('é', 50)])->assertSessionHasNoErrors();

    $this->post(route('admin.tags.store'), ['name' => str_repeat('é', 51)])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Le nom ne doit pas dépasser 50 caractères.']);

    expect(Tag::query()->pluck('name')->all())->toBe([str_repeat('é', 50)]);
});

it('refuses a name already taken, ignoring case (E05-REQ-37)', function (string $existing, string $name) {
    makeTag($existing);
    $other = makeTag('retour');

    $this->post(route('admin.tags.store'), ['name' => $name])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Ce tag existe déjà.']);
    $this->put(route('admin.tags.update', $other->id), ['name' => $name])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Ce tag existe déjà.']);

    expect(Tag::query()->orderBy('id')->pluck('name')->all())->toBe([$existing, 'retour']);
})->with([
    'ascii' => ['livraison', 'Livraison'],
    'accented' => ['échange', 'ÉCHANGE'],
]);

it('refuses, without a server error, a name saved between the check and the write (E05-REQ-37)', function () {
    // Une autre création passe juste avant l'écriture : l'index unique refuse.
    Tag::creating(function (): void {
        DB::table('tags')->insert(['name' => 'LIVRAISON']);
    });

    $this->post(route('admin.tags.store'), ['name' => 'livraison'])
        ->assertStatus(302)
        ->assertSessionHasErrors(['name' => 'Ce tag existe déjà.']);

    expect(Tag::query()->count())->toBe(0);
});

it('answers 404 for an unknown tag', function () {
    $this->put(route('admin.tags.update', 999999), ['name' => 'x'])->assertNotFound();
    $this->delete(route('admin.tags.destroy', 999999))->assertNotFound();
    $this->put('/admin/tags/abc', ['name' => 'x'])->assertNotFound();
    $this->delete('/admin/tags/abc')->assertNotFound();
});
