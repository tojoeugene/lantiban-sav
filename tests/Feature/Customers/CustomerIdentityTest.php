<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

function identityCount(): int
{
    return DB::table('customer_identities')->count();
}

it('links an existing participant to a customer without creating a participant (E04-REQ-04)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $customer = Customer::factory()->create();
    $participants = TelegramParticipant::query()->count();

    $this->post(route('customers.identities.store', $customer), ['participant_id' => $participant->id])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Identité liée.');

    expect($customer->participants()->pluck('telegram_participants.id')->all())->toBe([$participant->id])
        ->and(TelegramParticipant::query()->count())->toBe($participants);
});

it('creates a customer and links the participant in one request (E04-REQ-04)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $participants = TelegramParticipant::query()->count();

    $this->from(route('participants.show', $participant))
        ->post(route('customers.store'), ['name' => 'Boutique Analakely', 'participant_id' => $participant->id])
        ->assertRedirect(route('participants.show', $participant));

    $customer = Customer::query()->sole();
    expect($customer->participants()->count())->toBe(1)
        ->and(identityCount())->toBe(1)
        ->and(TelegramParticipant::query()->count())->toBe($participants);
});

it('refuses an unknown participant on create and on link, changing nothing', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $customer = Customer::factory()->create();

    $this->post(route('customers.store'), ['name' => 'Nouvelle', 'participant_id' => 999999])
        ->assertSessionHasErrors('participant_id');
    $this->post(route('customers.identities.store', $customer), ['participant_id' => 999999])
        ->assertSessionHasErrors('participant_id');
    $this->post(route('customers.identities.store', $customer), [])
        ->assertSessionHasErrors('participant_id');

    expect(Customer::query()->count())->toBe(1)
        ->and(identityCount())->toBe(0);
});

it('shows two identities on a customer and accepts the same identity on a second customer, refusing a repeat (E04-REQ-05)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    [$p1, $p2] = [TelegramParticipant::factory()->create(['first_name' => 'Andry', 'last_name' => null]), TelegramParticipant::factory()->create(['first_name' => 'Zo', 'last_name' => null])];
    [$c1, $c2] = [Customer::factory()->create(), Customer::factory()->create()];

    $this->post(route('customers.identities.store', $c1), ['participant_id' => $p1->id])->assertSessionHasNoErrors();
    $this->post(route('customers.identities.store', $c1), ['participant_id' => $p2->id])->assertSessionHasNoErrors();
    $this->post(route('customers.identities.store', $c2), ['participant_id' => $p1->id])->assertSessionHasNoErrors();

    $identities = inertiaGet(route('customers.show', $c1))->assertOk()->json('props.identities');
    expect(array_column($identities, 'name'))->toBe(['Andry', 'Zo'])
        ->and(identityCount())->toBe(3);

    $this->post(route('customers.identities.store', $c1), ['participant_id' => $p1->id])
        ->assertSessionHasErrors(['participant_id' => 'Cette identité est déjà liée à ce client.']);

    expect(identityCount())->toBe(3);
});

it('unlinks an identity and keeps the customer, the participant and its messages (E04-REQ-06)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $customer = Customer::factory()->create();
    $customer->participants()->attach($participant);
    Message::factory()->for($data['conversations']['S-open'])->create(['sender_participant_id' => $participant->id]);

    $this->delete(route('customers.identities.destroy', [$customer, $participant]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Identité déliée.');

    expect(identityCount())->toBe(0)
        ->and(Customer::query()->count())->toBe(1)
        ->and(TelegramParticipant::query()->whereKey($participant->id)->exists())->toBeTrue()
        ->and(Message::query()->where('sender_participant_id', $participant->id)->count())->toBe(1);

    $this->delete(route('customers.identities.destroy', [$customer, $participant]))->assertNotFound();
});

it('answers 404 when unlinking an unknown customer or participant', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $customer = Customer::factory()->create();
    $participant = TelegramParticipant::factory()->create();

    $this->delete(route('customers.identities.destroy', [$customer->id + 100, $participant]))->assertNotFound();
    $this->delete(route('customers.identities.destroy', [$customer, $participant->id + 100]))->assertNotFound();
});

it('lets only one link survive two identical links in a row (race-safe insert)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $customer = Customer::factory()->create();

    DB::table('customer_identities')->insert(['customer_id' => $customer->id, 'telegram_participant_id' => $participant->id, 'created_at' => now(), 'updated_at' => now()]);

    // La contrainte d'unicité refuse la paire ; l'action n'abandonne pas la transaction.
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $participant->id])
        ->assertSessionHasErrors('participant_id');

    expect(identityCount())->toBe(1);
});

it('finds customers for the link dialog by a part of the name, capped at 20, only for who can manage (E04-REQ-04)', function () {
    $data = conversationPerimeter();
    $participant = TelegramParticipant::factory()->create();
    foreach (range(1, 25) as $i) {
        Customer::factory()->create(['name' => sprintf('Depot %02d', $i), 'email' => null]);
    }
    Customer::factory()->create(['name' => 'Boutique Analakely', 'email' => 'a@b.test']);
    Customer::factory()->create(['name' => '100% Bio']);
    $url = fn (string $query) => route('participants.show', $participant).$query;
    $options = fn (string $query) => $this->get($url($query), [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'participants/Show', 'X-Inertia-Partial-Data' => 'customerOptions'])->assertOk()->json('props.customerOptions');

    $this->actingAs($data['users']['agent']);
    $all = $options('');
    $found = $options('?recherche_client=ANALAK');
    $escaped = $options('?recherche_client=%25');

    expect($all)->toHaveCount(20)
        ->and($all[0]['name'])->toBe('100% Bio')
        ->and($found)->toBe([['id' => Customer::query()->where('name', 'Boutique Analakely')->value('id'), 'name' => 'Boutique Analakely', 'email' => 'a@b.test']])
        ->and(array_column($escaped, 'name'))->toBe(['100% Bio']);

    $this->actingAs($data['users']['observer']);
    expect($options('?recherche_client=ANALAK'))->toBe([]);
});

it('does not send the customer options unless they are requested', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();

    $props = inertiaGet(route('participants.show', $participant))->assertOk()->json('props');

    expect($props)->not->toHaveKey('customerOptions');
});
