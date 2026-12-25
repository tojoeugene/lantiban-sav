<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Customers\Models\Customer;
use Database\Factories\CustomerFactory;
use Database\Factories\TelegramParticipantFactory;
use Illuminate\Support\Facades\Date;

/*
 * Historique des fiches client et participant (F18, Q54, Q66, Q76) : 50
 * dernières lignes dont la fiche est le sujet, phrases construites par le
 * serveur.
 */

beforeEach(function () {
    $this->data = conversationPerimeter();
    $this->actingAs($this->data['users']['agent']);
    $this->participant = TelegramParticipantFactory::new()->create(['first_name' => 'Andry', 'last_name' => '']);
});

it('shows on the customer page who created, changed, linked and tagged, newest first (E05-REQ-41)', function () {
    Date::setTestNow('2026-12-20 10:00:00');
    $this->post(route('customers.store'), ['name' => 'Boutique Analakely'])->assertSessionHasNoErrors();
    $customer = Customer::query()->sole();

    Date::setTestNow('2026-12-20 11:00:00');
    $this->put(route('customers.update', $customer), ['name' => 'Boutique Analakely', 'phone' => '034 00 000 00'])
        ->assertSessionHasNoErrors();
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $this->participant->id])
        ->assertSessionHasNoErrors();
    Date::setTestNow('2026-12-21 08:30:00');
    addTag('clients', $customer->id, makeTag('livraison')->id)->assertSessionHasNoErrors();

    $history = inertiaGet(route('customers.show', $customer))->assertOk()->json('props.history');

    expect(array_column($history, 'sentence'))->toBe([
        'a ajouté le tag « livraison »',
        "a lié l'identité Andry",
        'a modifié le téléphone',
        'a créé la fiche',
    ])
        ->and(array_column($history, 'author'))->toBe(['Hery R.', 'Hery R.', 'Hery R.', 'Hery R.'])
        ->and(array_column($history, 'at'))->toBe([
            '2026-12-21T08:30:00Z',
            '2026-12-20T11:00:00Z',
            '2026-12-20T11:00:00Z',
            '2026-12-20T10:00:00Z',
        ])
        // Les champs sont nommés, jamais leurs valeurs (Q54).
        ->and(json_encode($history))->not->toContain('034');
});

it('names several changed fields and the current name of an unlinked identity', function () {
    $customer = CustomerFactory::new()->create(['name' => 'Boutique']);
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $this->participant->id]);
    $this->delete(route('customers.identities.destroy', [$customer, $this->participant]))->assertSessionHasNoErrors();
    $this->put(route('customers.update', $customer), ['name' => 'Boutique 2', 'email' => 'a@b.mg', 'phone' => '1', 'notes' => 'n'])
        ->assertSessionHasNoErrors();
    $this->participant->update(['first_name' => 'Andrianina']);

    expect(array_column(inertiaGet(route('customers.show', $customer))->json('props.history'), 'sentence'))->toBe([
        "a modifié le nom, l'e-mail, le téléphone et les notes",
        "a délié l'identité Andrianina",
        "a lié l'identité Andrianina",
    ]);
});

it('shows on the participant page only the lines of which it is the subject (Q76)', function () {
    $customer = CustomerFactory::new()->create();
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $this->participant->id]);
    $tag = makeTag('livraison');
    addTag('participants', $this->participant->id, $tag->id)->assertSessionHasNoErrors();
    removeTag('participants', $this->participant->id, $tag->id)->assertSessionHasNoErrors();

    $history = inertiaGet(route('participants.show', $this->participant))->assertOk()->json('props.history');

    expect(array_column($history, 'sentence'))->toBe(['a retiré le tag « livraison »', 'a ajouté le tag « livraison »']);
});

it('keeps the 50 newest lines (E05-REQ-41)', function (string $element) {
    $subject = $element === 'clients' ? CustomerFactory::new()->create() : $this->participant;
    $action = $element === 'clients' ? ActivityAction::CustomerTagAdded : ActivityAction::ParticipantTagAdded;

    foreach (range(1, 55) as $number) {
        app(ActivityLogger::class)->record($this->data['users']['agent'], $action, $subject, ['tag_id' => $number, 'name' => "t{$number}"]);
    }

    $history = inertiaGet(route($element === 'clients' ? 'customers.show' : 'participants.show', $subject->getKey()))
        ->assertOk()
        ->json('props.history');

    expect($history)->toHaveCount(50)
        ->and($history[0]['sentence'])->toBe('a ajouté le tag « t55 »')
        ->and($history[49]['sentence'])->toBe('a ajouté le tag « t6 »');
})->with(['clients', 'participants']);

it('shows the history of a customer to whoever sees the card (Q66)', function (string $role) {
    $customer = CustomerFactory::new()->create();
    addTag('clients', $customer->id, makeTag('livraison')->id)->assertSessionHasNoErrors();
    $this->actingAs($this->data['users'][$role]);

    expect(inertiaGet(route('customers.show', $customer))->assertOk()->json('props.history'))->toHaveCount(1);
})->with(['observer', 'intervenant']);
