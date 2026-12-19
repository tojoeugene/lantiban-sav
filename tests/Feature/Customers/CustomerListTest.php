<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Telegram\Models\TelegramParticipant;

/**
 * Props de la liste des clients vue par l'utilisateur connecté.
 *
 * @return array<string, mixed>
 */
function customerListProps(string $query = ''): array
{
    return inertiaGet(route('customers.index').$query)->assertOk()->json('props');
}

it('lists 50 customers per page sorted by lower(name) then id, with their identity count (E04-REQ-03)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['observer']);
    $names = [];
    foreach (range(1, 60) as $i) {
        $names[$i] = sprintf('Client %02d', $i);
        Customer::factory()->create(['name' => $names[$i]]);
    }
    $analakely = Customer::factory()->create(['name' => 'Boutique Analakely']);
    $analakely->participants()->attach(TelegramParticipant::factory()->count(2)->create());

    $first = customerListProps();
    $second = customerListProps('?page=2');

    expect($first['customers']['data'])->toHaveCount(50)
        ->and($first['customers']['data'][0]['name'])->toBe('Boutique Analakely')
        ->and($first['customers']['data'][0]['identitiesCount'])->toBe(2)
        ->and($first['customers']['data'][1]['name'])->toBe('Client 01')
        ->and($first['customers']['data'][1]['identitiesCount'])->toBe(0)
        ->and($first['customers']['pagination']['lastPage'])->toBe(2)
        ->and($second['customers']['data'])->toHaveCount(11)
        ->and($first['can']['manage'])->toBeFalse();
});

it('orders case-insensitively, then by creation order for equal names', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $b = Customer::factory()->create(['name' => 'bravo']);
    $a2 = Customer::factory()->create(['name' => 'Alpha']);
    $a1 = Customer::factory()->create(['name' => 'alpha']);
    $c = Customer::factory()->create(['name' => 'Charlie']);

    $ids = array_column(customerListProps()['customers']['data'], 'id');

    expect($ids)->toBe([$a2->id, $a1->id, $b->id, $c->id]);
});

it('filters on a part of the name without regard to case, and keeps the filter in the pagination links', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    Customer::factory()->create(['name' => 'Boutique Analakely']);
    Customer::factory()->create(['name' => 'Garage Tana']);
    foreach (range(1, 55) as $i) {
        Customer::factory()->create(['name' => "Analakely depot {$i}"]);
    }

    $props = customerListProps('?nom=ANALAK');

    expect($props['customers']['data'])->toHaveCount(50)
        ->and($props['customers']['pagination']['total'])->toBe(56)
        ->and($props['customers']['pagination']['nextUrl'])->toContain('nom=ANALAK')
        ->and($props['filters']['nom'])->toBe('ANALAK')
        ->and(array_column(customerListProps('?nom=garage')['customers']['data'], 'name'))->toBe(['Garage Tana']);
});

it('treats % and _ in the filter as plain characters', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    Customer::factory()->create(['name' => '100% Bio']);
    Customer::factory()->create(['name' => 'Autre']);

    expect(array_column(customerListProps('?nom=%25')['customers']['data'], 'name'))->toBe(['100% Bio'])
        ->and(customerListProps('?nom=_')['customers']['data'])->toBe([]);
});

it('redirects a page beyond the last to the last page, keeping the filter', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    foreach (range(1, 60) as $i) {
        Customer::factory()->create(['name' => "Client {$i}"]);
    }

    $this->get(route('customers.index', ['page' => 9]))->assertRedirect(route('customers.index', ['page' => 2]));
    $this->get(route('customers.index', ['nom' => 'client', 'page' => 9]))->assertRedirect(route('customers.index', ['nom' => 'client', 'page' => 2]));
});

it('shows an empty list without error', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $props = customerListProps();

    expect($props['customers']['data'])->toBe([])
        ->and($props['customers']['pagination']['total'])->toBe(0)
        ->and($props['filters']['nom'])->toBeNull();
});
