<?php

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;

/**
 * Rechargement partiel de `customerOptions` sur la page d'une conversation,
 * comme le fait le dialogue « Lier à un client » (Q54 §3).
 *
 * @return array<int, array{id: int, name: string, email: string|null}>
 */
function conversationCustomerOptions(Conversation $conversation, string $query = ''): array
{
    return test()->get(route('conversations.show', $conversation).$query, [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'conversations/Index',
        'X-Inertia-Partial-Data' => 'customerOptions',
    ])->assertOk()->json('props.customerOptions');
}

it('proposes the matching customers to who can link, and none to who cannot (E04-REQ-04)', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    Customer::factory()->create(['name' => 'Boutique Analakely', 'email' => 'a@b.test']);
    Customer::factory()->create(['name' => 'Garage Tana']);

    $this->actingAs($data['users']['agent']);
    $found = conversationCustomerOptions($conversation, '?recherche_client=ANALAK');
    $all = conversationCustomerOptions($conversation);
    $this->actingAs($data['users']['observer']);
    $observer = conversationCustomerOptions($conversation, '?recherche_client=ANALAK');

    expect(array_column($found, 'name'))->toBe(['Boutique Analakely'])
        ->and($found[0]['email'])->toBe('a@b.test')
        ->and(array_column($all, 'name'))->toBe(['Boutique Analakely', 'Garage Tana'])
        ->and($observer)->toBe([]);
});

it('does not send the options with a normal visit, and a partial reload does not reset the unread counter', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $conversation->forceFill(['unread_count' => 4])->save();
    $this->actingAs($data['users']['agent']);

    conversationCustomerOptions($conversation, '?recherche_client=x');

    expect($conversation->fresh()->unread_count)->toBe(4);

    $props = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props');

    expect($props)->not->toHaveKey('customerOptions')
        ->and($conversation->fresh()->unread_count)->toBe(0);
});
