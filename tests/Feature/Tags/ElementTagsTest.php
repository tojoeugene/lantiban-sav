<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tags\Models\Tag;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Tags d'un élément (F13, F18, Q66, Q76) : ajout, retrait, affichage et
 * historique, sur les quatre types d'éléments.
 */

beforeEach(function () {
    $this->data = ticketConversation();
    $this->elements = [
        'conversations' => ['conversation', $this->data['conversations']['G']->id, 'conversations.show'],
        'tickets' => ['ticket', createEditableTicket($this->data)->id, 'tickets.show'],
        'clients' => ['customer', $this->data['customers']['boutique']->id, 'customers.show'],
        'participants' => ['participant', TelegramParticipantFactory::new()->create()->id, 'participants.show'],
    ];
    $this->actingAs($this->data['users']['agent']);
});

it('adds a tag to each kind of element and removes it from that element only (E05-REQ-38, E05-REQ-40)', function (string $element) {
    [$type, $id, $page] = $this->elements[$element];
    $delivery = makeTag('livraison');
    $appel = makeTag('Appel');

    // Le même tag sur les quatre éléments : le retrait n'en touche qu'un.
    foreach ($this->elements as $segment => [, $other]) {
        addTag($segment, $other, $delivery->id)->assertRedirect()->assertSessionHasNoErrors();
    }
    addTag($element, $id, $appel->id)->assertRedirect(route($page, $id));

    expect(inertiaGet(route($page, $id))->assertOk()->json('props.tags'))->toBe([
        ['id' => $appel->id, 'name' => 'Appel'],
        ['id' => $delivery->id, 'name' => 'livraison'],
    ]);

    removeTag($element, $id, $delivery->id)->assertRedirect(route($page, $id))->assertSessionHasNoErrors();

    expect(inertiaGet(route($page, $id))->json('props.tags'))->toBe([['id' => $appel->id, 'name' => 'Appel']])
        ->and(tagLinks())->toHaveCount(4)
        ->and(tagLinks())->not->toContain("{$delivery->id}:{$type}:{$id}");

    $log = ActivityLog::query()->where('action', "{$type}.tag_removed")->sole();
    expect($log->user_id)->toBe($this->data['users']['agent']->id)
        ->and($log->subject_type)->toBe($type)
        ->and($log->subject_id)->toBe($id)
        ->and($log->details)->toEqual(['tag_id' => $delivery->id, 'name' => 'livraison']);
})->with(['conversations', 'tickets', 'clients', 'participants']);

it('writes nothing for a tag already there, nor for a tag already gone or deleted (E05-REQ-38)', function (string $element) {
    [$type, $id] = $this->elements[$element];
    $tag = makeTag('livraison');
    $never = makeTag('retour');

    addTag($element, $id, $tag->id)->assertStatus(302);
    addTag($element, $id, $tag->id)->assertStatus(302)->assertSessionHasNoErrors();
    removeTag($element, $id, $never->id)->assertStatus(302)->assertSessionHasNoErrors();
    removeTag($element, $id, $tag->id)->assertStatus(302);
    removeTag($element, $id, $tag->id)->assertStatus(302)->assertSessionHasNoErrors();

    addTag($element, $id, $never->id)->assertStatus(302);
    $never->delete();
    removeTag($element, $id, $never->id)->assertStatus(302)->assertSessionHasNoErrors();

    expect(ActivityLog::query()->where('action', 'like', "{$type}.tag_%")->orderBy('id')->pluck('action')->all())
        ->toBe(["{$type}.tag_added", "{$type}.tag_removed", "{$type}.tag_added"])
        ->and(tagLinks())->toBe([]);
})->with(['conversations', 'tickets', 'clients', 'participants']);

it('refuses an unknown, malformed or deleted tag (E05-REQ-38)', function (mixed $tagId) {
    [, $id] = $this->elements['tickets'];
    $deleted = makeTag('livraison');
    $deleted->delete();

    addTag('tickets', $id, $tagId === 'deleted' ? $deleted->id : $tagId)
        ->assertStatus(302)
        ->assertSessionHasErrors(['tag_id' => 'Choisissez un tag de la liste.']);

    expect(tagLinks())->toBe([])
        ->and(ActivityLog::query()->where('action', 'ticket.tag_added')->count())->toBe(0);
})->with([
    'absent' => [null],
    'deleted' => ['deleted'],
    'unknown' => [999999],
    'text' => ['abc'],
    'negative' => [-1],
    'decimal' => ['1.5'],
    'too large' => ['99999999999999999999'],
    'array' => [[1]],
]);

it('refuses a tag deleted between the validation and the write', function () {
    [, $id] = $this->elements['clients'];
    $tag = makeTag('livraison');
    // La suppression passe juste avant la lecture verrouillée de l'action.
    $deleted = false;
    DB::listen(function ($query) use ($tag, &$deleted): void {
        if (! $deleted && str_contains($query->sql, 'count(*)') && str_contains($query->sql, '"tags"')) {
            $deleted = true;
            DB::table('tags')->where('id', $tag->id)->delete();
        }
    });

    addTag('clients', $id, $tag->id)
        ->assertStatus(302)
        ->assertSessionHasErrors(['tag_ids' => 'Choisissez un tag de la liste.']);

    expect($deleted)->toBeTrue()
        ->and(tagLinks())->toBe([]);
});

it('answers 404 for an element that is not a kind that carries tags', function () {
    $tag = makeTag('livraison');

    $this->post('/messages/1/tags', ['tag_id' => $tag->id])->assertNotFound();
    $this->post('/tickets/abc/tags', ['tag_id' => $tag->id])->assertNotFound();
    $this->delete('/tickets/1/tags/abc')->assertNotFound();
});

it('keeps the modification date of a ticket (E05-REQ-38)', function () {
    [, $id] = $this->elements['tickets'];
    $tag = makeTag('livraison');
    $before = DB::table('tickets')->where('id', $id)->value('updated_at');
    Date::setTestNow(now()->addDay());

    addTag('tickets', $id, $tag->id)->assertSessionHasNoErrors();
    removeTag('tickets', $id, $tag->id)->assertSessionHasNoErrors();

    expect(DB::table('tickets')->where('id', $id)->value('updated_at'))->toBe($before);
});

it('sends nothing to Telegram and queues no job for a tag (E05-REQ-40)', function () {
    [, $id] = $this->elements['conversations'];
    $tag = makeTag('livraison');
    Queue::fake();
    Http::fake();

    addTag('conversations', $id, $tag->id)->assertSessionHasNoErrors();
    removeTag('conversations', $id, $tag->id)->assertSessionHasNoErrors();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('says who added or removed a tag in the history of the conversation and of the ticket (E05-REQ-41)', function () {
    Date::setTestNow('2026-12-20 10:00:00');
    $tag = makeTag('livraison');

    foreach (['conversations' => 'conversationHistory', 'tickets' => 'history'] as $element => $prop) {
        [, $id, $page] = $this->elements[$element];
        addTag($element, $id, $tag->id)->assertSessionHasNoErrors();
        removeTag($element, $id, $tag->id)->assertSessionHasNoErrors();

        $entries = inertiaGet(route($page, $id))->assertOk()->json("props.{$prop}");

        expect(array_column(array_slice($entries, 0, 2), 'sentence'))
            ->toBe(['a retiré le tag « livraison »', 'a ajouté le tag « livraison »'])
            ->and($entries[0]['author'])->toBe('Hery R.')
            ->and($entries[0]['at'])->toBe('2026-12-20T10:00:00Z');
    }
});

it('shows the tags without any right to change them to who cannot apply tags (E05-REQ-40)', function () {
    $tag = makeTag('livraison');
    foreach ($this->elements as $segment => [, $id]) {
        addTag($segment, $id, $tag->id)->assertSessionHasNoErrors();
    }
    $this->actingAs($this->data['users']['observer']);

    foreach ($this->elements as [, $id, $page]) {
        $props = inertiaGet(route($page, $id))->assertOk()->json('props');

        expect($props['tags'])->toBe([['id' => $tag->id, 'name' => 'livraison']])
            ->and($props['auth']['permissions'])->not->toContain('tags.apply', 'tags.manage');
    }
});

it('gives the choices of the tag menu only when asked, and only to who can apply tags', function () {
    [, $id] = $this->elements['tickets'];
    makeTag('retour');
    makeTag('Appel');

    $ask = fn () => $this->get(route('tickets.show', $id), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'tickets/Show',
        'X-Inertia-Partial-Data' => 'tagOptions',
    ])->assertOk();

    expect(inertiaGet(route('tickets.show', $id))->json('props'))->not->toHaveKey('tagOptions')
        ->and(array_column($ask()->json('props.tagOptions'), 'name'))->toBe(['Appel', 'retour']);

    $this->actingAs($this->data['users']['observer']);
    expect($ask()->json('props.tagOptions'))->toBe([]);
});

it('tags a conversation, a ticket, a customer and a participant, and keeps the elements when the tag goes (story Verify)', function () {
    $supervisor = $this->data['users']['supervisor'];
    $this->actingAs($supervisor);
    $this->post(route('admin.tags.store'), ['name' => 'livraison'])->assertSessionHasNoErrors();
    $tag = Tag::query()->sole();

    $this->actingAs($this->data['users']['agent']);
    foreach ($this->elements as $segment => [, $id, $page]) {
        addTag($segment, $id, $tag->id)->assertSessionHasNoErrors();
        expect(inertiaGet(route($page, $id))->json('props.tags'))->toBe([['id' => $tag->id, 'name' => 'livraison']]);
    }
    $this->post(route('admin.tags.store'), ['name' => 'urgent'])->assertForbidden();
    $this->actingAs($this->data['users']['intervenant']);
    addTag('tickets', $this->elements['tickets'][1], $tag->id)->assertForbidden();

    $this->actingAs($supervisor);
    $this->delete(route('admin.tags.destroy', $tag->id))->assertRedirect();

    foreach ($this->elements as [, $id, $page]) {
        expect(inertiaGet(route($page, $id))->assertOk()->json('props.tags'))->toBe([]);
    }
    expect(tagLinks())->toBe([])
        ->and(array_column(inertiaGet(route('customers.show', $this->elements['clients'][1]))->json('props.history'), 'sentence'))
        ->toContain('a ajouté le tag « livraison »');
});
