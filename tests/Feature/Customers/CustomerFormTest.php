<?php

use App\Domain\Customers\Models\Customer;
use Illuminate\Support\Str;

/**
 * Saisie valide d'une fiche client.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerInput(array $overrides = []): array
{
    return [
        'name' => 'Boutique Analakely',
        'email' => 'contact@analakely.test',
        'phone' => '+261 34 00 000 00',
        'notes' => '',
        ...$overrides,
    ];
}

it('creates a customer then edits its phone (E04-REQ-01)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $created = $this->post(route('customers.store'), customerInput());
    $customer = Customer::query()->sole();

    $created->assertRedirect(route('customers.show', $customer));
    expect($customer->name)->toBe('Boutique Analakely')
        ->and($customer->email)->toBe('contact@analakely.test')
        ->and($customer->phone)->toBe('+261 34 00 000 00')
        ->and($customer->notes)->toBeNull();

    $this->put(route('customers.update', $customer), customerInput(['phone' => '034 11 111 11']))
        ->assertRedirect();

    expect($customer->fresh()->phone)->toBe('034 11 111 11')
        ->and($customer->fresh()->name)->toBe('Boutique Analakely');
});

it('flashes a toast after creating and after saving', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->post(route('customers.store'), customerInput())->assertSessionHas('inertia.flash_data.toast.message', 'Client créé.');

    $customer = Customer::query()->sole();
    $this->put(route('customers.update', $customer), customerInput(['name' => 'Analakely 2']))
        ->assertSessionHas('inertia.flash_data.toast.message', 'Client enregistré.');
});

it('trims the input and stores an emptied optional field as null', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->post(route('customers.store'), customerInput(['name' => '  Boutique  ', 'email' => '   ', 'phone' => '', 'notes' => '  note  ']))
        ->assertRedirect();

    $customer = Customer::query()->sole();
    expect($customer->name)->toBe('Boutique')
        ->and($customer->email)->toBeNull()
        ->and($customer->phone)->toBeNull()
        ->and($customer->notes)->toBe('note');
});

it('refuses an invalid customer with the Q50 messages and creates nothing (E04-REQ-02)', function (array $input, string $field, string $message) {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->from(route('customers.index'))
        ->post(route('customers.store'), customerInput($input))
        ->assertRedirect(route('customers.index'))
        ->assertSessionHasErrors([$field => $message]);

    expect(Customer::query()->count())->toBe(0);
})->with([
    'empty name' => [['name' => ''], 'name', 'Saisissez le nom du client.'],
    'bad email' => [['email' => 'abc'], 'email', 'Adresse e-mail invalide.'],
    'notes 4097' => [['notes' => str_repeat('a', 4097)], 'notes', 'Ce champ ne doit pas dépasser 4 096 caractères.'],
    'name 256' => [['name' => str_repeat('a', 256)], 'name', 'Ce champ ne doit pas dépasser 255 caractères.'],
    'phone 51' => [['phone' => str_repeat('1', 51)], 'phone', 'Ce champ ne doit pas dépasser 50 caractères.'],
    'email 256' => [['email' => Str::repeat('a', 250).'@b.test'], 'email', 'Ce champ ne doit pas dépasser 255 caractères.'],
]);

it('accepts the exact limits', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->post(route('customers.store'), customerInput([
        'name' => str_repeat('a', 255),
        'phone' => str_repeat('1', 50),
        'notes' => str_repeat('n', 4096),
    ]))->assertSessionHasNoErrors();

    expect(Customer::query()->count())->toBe(1);
});

it('refuses an invalid edit and keeps the saved values', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $customer = Customer::factory()->create(['name' => 'Boutique']);

    $this->put(route('customers.update', $customer), customerInput(['name' => '']))
        ->assertSessionHasErrors(['name' => 'Saisissez le nom du client.']);

    expect($customer->fresh()->name)->toBe('Boutique');
});

it('allows two customers with the same name', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->post(route('customers.store'), customerInput())->assertRedirect();
    $this->post(route('customers.store'), customerInput())->assertRedirect();

    expect(Customer::query()->count())->toBe(2);
});
