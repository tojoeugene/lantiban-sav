<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramParticipant;
use Database\Factories\TelegramChatFactory;
use Database\Factories\TicketFactory;
use Illuminate\Support\Carbon;

/**
 * Participant P lié à la fiche c1 ; P a écrit dans S-open (Support) et dans
 * L-free (Logistique), L-free un jour plus tard.
 *
 * @param  array<string, mixed>  $data
 * @return array{0: Customer, 1: TelegramParticipant}
 */
function linkedCustomerWithMessages(array $data): array
{
    $participant = TelegramParticipant::factory()->create(['first_name' => 'Andry', 'last_name' => 'Rakoto', 'username' => 'andry_r']);
    $customer = Customer::factory()->create(['name' => 'Boutique Analakely']);
    $customer->participants()->attach($participant);

    foreach (['S-open' => '2026-12-01 08:00:00', 'L-free' => '2026-12-02 08:00:00'] as $name => $at) {
        $conversation = $data['conversations'][$name];
        $conversation->forceFill(['last_message_at' => Carbon::parse($at, 'UTC')])->save();
        Message::factory()->for($conversation)->create(['sender_participant_id' => $participant->id]);
    }

    return [$customer, $participant];
}

it('shows the customer, its identities and only the conversations of the agent perimeter (E04-REQ-10)', function () {
    $data = conversationPerimeter();
    [$customer, $participant] = linkedCustomerWithMessages($data);
    $this->actingAs($data['users']['agent']);

    $props = inertiaGet(route('customers.show', $customer))->assertOk()->json('props');

    expect($props['customer'])->toBe(['id' => $customer->id, 'name' => 'Boutique Analakely', 'email' => null, 'phone' => null, 'notes' => null])
        ->and($props['identities'])->toBe([['id' => $participant->id, 'name' => 'Andry Rakoto', 'username' => 'andry_r', 'telegramId' => $participant->telegram_user_id]])
        ->and(array_column($props['conversations'], 'id'))->toBe([$data['conversations']['S-open']->id])
        ->and($props['conversations'][0])->toMatchArray(['kind' => 'private', 'status' => 'open', 'team' => ['id' => $data['teams']['Support']->id, 'name' => 'Support']]);
});

it('shows every conversation to the administrator, most recent first', function () {
    $data = conversationPerimeter();
    [$customer] = linkedCustomerWithMessages($data);
    $this->actingAs($data['users']['admin']);

    $conversations = inertiaGet(route('customers.show', $customer))->assertOk()->json('props.conversations');

    expect(array_column($conversations, 'id'))->toBe([$data['conversations']['L-free']->id, $data['conversations']['S-open']->id]);
});

it('gives the intervenant the customer but null conversations (E04-REQ-10)', function () {
    $data = conversationPerimeter();
    [$customer] = linkedCustomerWithMessages($data);
    $this->actingAs($data['users']['intervenant']);

    $props = inertiaGet(route('customers.show', $customer))->assertOk()->json('props');

    expect($props['conversations'])->toBeNull()
        ->and($props['customer']['name'])->toBe('Boutique Analakely')
        ->and($props['can']['manage'])->toBeFalse();
});

it('lists no conversation for a customer without identity, and ignores outgoing and internal messages', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $lonely = Customer::factory()->create();
    $participant = TelegramParticipant::factory()->create();
    $linked = Customer::factory()->create();
    $linked->participants()->attach($participant);
    // Le participant n'apparaît que comme auteur d'un message sortant : pas de conversation liée.
    Message::factory()->for($data['conversations']['S-open'])->outgoing($data['users']['agent'])->create(['sender_participant_id' => $participant->id]);

    expect(inertiaGet(route('customers.show', $lonely))->assertOk()->json('props.conversations'))->toBe([])
        ->and(inertiaGet(route('customers.show', $linked))->assertOk()->json('props.conversations'))->toBe([]);
});

it('caps the related conversations at 50, most recent first', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['admin']);
    $participant = TelegramParticipant::factory()->create();
    $customer = Customer::factory()->create();
    $customer->participants()->attach($participant);
    foreach (range(1, 55) as $i) {
        $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $data['conversations']['S-open']->chat->telegram_bot_id]);
        $conversation = Conversation::factory()->forChat($chat)->lastMessageAt(Carbon::parse('2026-01-01', 'UTC')->addDays($i))->create();
        Message::factory()->for($conversation)->create(['sender_participant_id' => $participant->id]);
    }

    $conversations = inertiaGet(route('customers.show', $customer))->assertOk()->json('props.conversations');

    expect($conversations)->toHaveCount(50)
        ->and($conversations[0]['lastMessageAt'])->toBe('2026-02-25T00:00:00Z');
});

it('lists the tickets of the customer within the perimeter, newest first (E04-REQ-22)', function () {
    $data = ticketPerimeter();
    $customer = Customer::factory()->create();
    $older = TicketFactory::new()->inTeam($data['teams']['Support'])->forCustomer($customer)
        ->createdAt(Carbon::parse('2026-12-01', 'UTC'))->create();
    $newer = TicketFactory::new()->inTeam($data['teams']['Support'])->forCustomer($customer)
        ->assignedTo($data['users']['agent'])->createdAt(Carbon::parse('2026-12-02', 'UTC'))->create();
    TicketFactory::new()->inTeam($data['teams']['Logistique'])->forCustomer($customer)->create();
    TicketFactory::new()->inTeam($data['teams']['Support'])->create();
    $this->actingAs($data['users']['agent']);

    $tickets = inertiaGet(route('customers.show', $customer))->assertOk()->json('props.tickets');

    expect(array_column($tickets, 'id'))->toBe([$newer->id, $older->id])
        ->and($tickets[0])->toBe([
            'id' => $newer->id,
            'number' => $newer->ticket_number,
            'title' => $newer->title,
            'status' => 'new',
            'priority' => 'normal',
            'dueAt' => null,
            'team' => ['id' => $data['teams']['Support']->id, 'name' => 'Support'],
            'assignee' => ['id' => $data['users']['agent']->id, 'name' => 'Hery R.'],
        ]);
});

it('shows all the tickets of the customer to the administrator, and caps them at 50', function () {
    $data = ticketPerimeter();
    $customer = Customer::factory()->create();
    TicketFactory::new()->count(52)->inTeam($data['teams']['Logistique'])->forCustomer($customer)->create();
    $this->actingAs($data['users']['admin']);

    expect(inertiaGet(route('customers.show', $customer))->assertOk()->json('props.tickets'))->toHaveCount(50);
});

it('gives an empty ticket list to a customer without ticket', function () {
    $data = ticketPerimeter();
    $customer = Customer::factory()->create();
    $this->actingAs($data['users']['agent']);

    expect(inertiaGet(route('customers.show', $customer))->assertOk()->json('props.tickets'))->toBe([]);
});
