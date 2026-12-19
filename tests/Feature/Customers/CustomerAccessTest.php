<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

it('lets every role read the list, a customer and a participant, with can.manage only for who may manage (E04-REQ-07)', function (string $role, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$role]);
    $customer = Customer::factory()->create();
    $participant = TelegramParticipant::factory()->create();
    $manage = $status === 302;

    expect(inertiaGet(route('customers.index'))->assertOk()->json('props.can.manage'))->toBe($manage)
        ->and(inertiaGet(route('customers.show', $customer))->assertOk()->json('props.can.manage'))->toBe($manage)
        ->and(inertiaGet(route('participants.show', $participant))->assertOk()->json('props.can.manage'))->toBe($manage);
})->with('customer manage roles');

it('shows the customers permission to every role for the navigation (E04-REQ-07)', function (string $role) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$role]);

    $permissions = inertiaGet(route('customers.index'))->assertOk()->json('props.auth.permissions');

    expect($permissions)->toContain(Permission::CustomersView->value);
})->with(['admin', 'supervisor', 'agent', 'observer', 'intervenant']);

it('answers 403 to store, update, link and unlink for roles without the permission, changing nothing (E04-REQ-08)', function (string $role, int $status) {
    $data = conversationPerimeter();
    $this->actingAs($data['users'][$role]);
    $customer = Customer::factory()->create(['name' => 'Boutique']);
    $participant = TelegramParticipant::factory()->create();
    $linked = TelegramParticipant::factory()->create();
    $customer->participants()->attach($linked);

    $responses = [
        $this->post(route('customers.store'), ['name' => 'Nouvelle']),
        $this->put(route('customers.update', $customer), ['name' => 'Changée']),
        $this->post(route('customers.identities.store', $customer), ['participant_id' => $participant->id]),
        $this->delete(route('customers.identities.destroy', [$customer, $linked])),
    ];

    foreach ($responses as $response) {
        if ($status === 403) {
            $response->assertForbidden();
        } else {
            expect($response->getStatusCode())->toBe(302);
        }
    }

    if ($status === 403) {
        expect(Customer::query()->count())->toBe(1)
            ->and($customer->fresh()->name)->toBe('Boutique')
            ->and(DB::table('customer_identities')->count())->toBe(1)
            ->and(ActivityLog::query()->count())->toBe(0);
    }
})->with('customer manage roles');

it('answers 403 before validating the input', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['observer']);

    $this->post(route('customers.store'), ['name' => ''])->assertForbidden();
});

it('redirects a guest to the login page', function () {
    $this->get(route('customers.index'))->assertRedirect(route('login'));
    $this->post(route('customers.store'), ['name' => 'X'])->assertRedirect(route('login'));
});

it('answers 404 for an unknown customer or participant', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->get(route('customers.show', 999999))->assertNotFound();
    $this->get(route('participants.show', 999999))->assertNotFound();
});
