<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Customers\Models\Customer;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Support\Facades\DB;

/**
 * @return list<array{action: string, subject_type: string, subject_id: int, details: array<string, mixed>|null}>
 */
function customerHistory(): array
{
    return ActivityLog::query()->orderBy('id')->get()->map(fn (ActivityLog $log): array => [
        'action' => $log->action,
        'subject_type' => $log->subject_type,
        'subject_id' => $log->subject_id,
        'details' => $log->details,
    ])->all();
}

it('writes the history of a customer in the same breath as the change (E04-REQ-13)', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();

    $this->post(route('customers.store'), ['name' => 'Boutique', 'phone' => '1'])->assertRedirect();
    $customer = Customer::query()->sole();
    $this->put(route('customers.update', $customer), ['name' => 'Boutique', 'phone' => '2'])->assertRedirect();
    $this->put(route('customers.update', $customer), ['name' => 'Boutique', 'phone' => '2'])->assertRedirect();
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $participant->id])->assertRedirect();
    $this->delete(route('customers.identities.destroy', [$customer, $participant]))->assertRedirect();

    expect(customerHistory())->toBe([
        ['action' => 'customer.created', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'details' => null],
        ['action' => 'customer.updated', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'details' => ['fields' => ['phone']]],
        ['action' => 'customer.identity_linked', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'details' => ['participant_id' => $participant->id]],
        ['action' => 'customer.identity_unlinked', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'details' => ['participant_id' => $participant->id]],
    ])->and(ActivityLog::query()->where('user_id', '!=', $data['users']['agent']->id)->count())->toBe(0);
});

it('writes created then linked when a customer is created from the link dialog', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();

    $this->post(route('customers.store'), ['name' => 'Boutique', 'participant_id' => $participant->id])->assertRedirect();

    expect(array_column(customerHistory(), 'action'))->toBe(['customer.created', 'customer.identity_linked']);
});

it('never writes a field value into the history', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    $this->post(route('customers.store'), ['name' => 'Secret Name', 'email' => 'secret@x.test', 'phone' => '0340000000', 'notes' => 'private note'])->assertRedirect();
    $customer = Customer::query()->sole();
    $this->put(route('customers.update', $customer), ['name' => 'Other Name', 'email' => 'other@x.test', 'phone' => '0341111111', 'notes' => 'other note']);

    $dump = json_encode(customerHistory(), JSON_THROW_ON_ERROR);
    expect($dump)->not->toContain('Secret')->not->toContain('secret@')->not->toContain('0340')->not->toContain('Other')
        ->and(ActivityLog::query()->where('action', 'customer.updated')->sole()->details)->toBe(['fields' => ['name', 'email', 'phone', 'notes']]);
});

it('rolls back the customer when the history cannot be written', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    $this->post(route('customers.store'), ['name' => 'Boutique'])->assertStatus(500);

    expect(Customer::query()->count())->toBe(0);
});

it('rolls back the link when the history cannot be written, and the customer with it', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $participant = TelegramParticipant::factory()->create();
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    $this->post(route('customers.store'), ['name' => 'Boutique', 'participant_id' => $participant->id])->assertStatus(500);
    $customer = Customer::factory()->create();
    $this->post(route('customers.identities.store', $customer), ['participant_id' => $participant->id])->assertStatus(500);

    expect(Customer::query()->count())->toBe(1)
        ->and(DB::table('customer_identities')->count())->toBe(0);
});

it('keeps the history when unlinking fails with 404', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);
    $customer = Customer::factory()->create();
    $participant = TelegramParticipant::factory()->create();

    $this->delete(route('customers.identities.destroy', [$customer, $participant]))->assertNotFound();

    expect(ActivityLog::query()->count())->toBe(0);
});
