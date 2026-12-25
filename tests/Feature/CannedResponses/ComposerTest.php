<?php

use App\Domain\CannedResponses\Models\CannedResponse;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Menu « Réponses prédéfinies » du composeur (F16, E05-REQ-45) : il lit la liste
 * et ne fait rien d'autre. L'insertion se passe dans le navigateur
 * (`lib/cannedResponses.test.ts`) ; l'envoi est celui d'une réponse ordinaire.
 */

beforeEach(function () {
    Queue::fake();
    $this->data = conversationPerimeter();
    $this->conversation = $this->data['conversations']['S-open'];
    $supervisor = $this->data['users']['supervisor'];
    $this->late = makeCannedResponse($supervisor, 'retard', 'Nous sommes en retard.');
    $this->hello = makeCannedResponse($supervisor, 'Accueil', "Bonjour,\nnous regardons cela.");
});

it('gives the sorted list to who may reply, creating no message and no job (E05-REQ-45)', function (string $role) {
    $this->actingAs($this->data['users'][$role]);
    $messages = Message::query()->count();

    expect(cannedResponsesProp($this->conversation))->toBe([
        ['id' => $this->hello->id, 'title' => 'Accueil', 'content' => "Bonjour,\nnous regardons cela."],
        ['id' => $this->late->id, 'title' => 'retard', 'content' => 'Nous sommes en retard.'],
    ])->and(Message::query()->count())->toBe($messages)
        ->and(DB::table('jobs')->count())->toBe(0);

    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with(['admin', 'supervisor', 'agent']);

it('gives an empty list to an observer (E05-REQ-45, INV-1)', function () {
    $this->actingAs($this->data['users']['observer']);

    expect(cannedResponsesProp($this->conversation))->toBe([]);
});

it('refuses the list without access to the conversation (INV-1)', function () {
    $headers = [...inertiaHeaders(), 'X-Inertia-Partial-Component' => 'conversations/Index', 'X-Inertia-Partial-Data' => 'cannedResponses'];

    $this->actingAs($this->data['users']['intervenant']);
    $this->get(route('conversations.show', $this->conversation), $headers)->assertForbidden();

    $this->actingAs($this->data['users']['agent']);
    $this->get(route('conversations.show', $this->data['conversations']['N-none']), $headers)->assertNotFound();
});

it('leaves the list out of an ordinary visit (E05-REQ-45)', function () {
    $this->actingAs($this->data['users']['agent']);

    expect(inertiaGet(route('conversations.show', $this->conversation))->assertOk()->json('props'))
        ->not->toHaveKey('cannedResponses');
});

it('gives an empty list when there is no response (E05-REQ-45)', function () {
    CannedResponse::query()->delete();
    $this->actingAs($this->data['users']['agent']);

    expect(cannedResponsesProp($this->conversation))->toBe([]);
});

// « Verify » de la story, d'un bout à l'autre.
it('lets an agent choose a response, change it and send it, and not manage it (E05-REQ-44, E05-REQ-45, INV-3)', function () {
    $agent = $this->data['users']['agent'];
    $this->actingAs($agent);

    $chosen = cannedResponsesProp($this->conversation)[0]['content'];

    expect(Message::query()->count())->toBe(0);
    Queue::assertNothingPushed();

    $edited = 'Bonjour Lova, '.$chosen.' Merci.';
    storeReply($this->conversation, ['content' => $edited])->assertSessionHasNoErrors();

    $message = Message::query()->sole();
    expect($message->content)->toBe($edited)
        ->and($message->send_status)->toBe(SendStatus::Pending)
        ->and($message->sender_user_id)->toBe($agent->id)
        ->and($this->hello->fresh()->content)->toBe($chosen);
    Queue::assertPushed(SendPendingMessages::class, 1);

    $this->get(route('admin.canned-responses.index'))->assertForbidden();
});
