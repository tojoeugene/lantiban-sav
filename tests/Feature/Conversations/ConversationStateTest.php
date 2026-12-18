<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Actions\ChangeConversationPriority;
use App\Domain\Conversations\Actions\ChangeConversationStatus;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Events\ConversationClosed;
use App\Domain\Conversations\Events\ConversationPriorityChanged;
use App\Domain\Conversations\Events\ConversationReopened;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Fermeture, réouverture et priorité d'une conversation (F06, R25, R17, Q46).
 */

it('closes then reopens a conversation with an explicit value and a toast each time', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    putStatus($conversation, 'closed')->assertRedirect(route('conversations.show', $conversation));
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
    $closed = inertiaGet(route('conversations.show', $conversation))->assertOk();
    expect($closed->json('props.conversation.status'))->toBe('closed');

    putStatus($conversation, 'open')->assertRedirect(route('conversations.show', $conversation));
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Open);
    $reopened = inertiaGet(route('conversations.show', $conversation))->assertOk();
    expect($reopened->json('props.conversation.status'))->toBe('open');
});

it('flashes the toast text for each status change', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    putStatus($conversation, 'closed')->assertSessionHas('inertia.flash_data.toast', [
        'type' => 'success',
        'message' => 'Conversation fermée. Elle se rouvrira au prochain message du client.',
    ]);
    putStatus($conversation, 'open')->assertSessionHas('inertia.flash_data.toast', [
        'type' => 'success',
        'message' => 'Conversation rouverte.',
    ]);
});

it('changes the priority without a toast and shows it in the detail props', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);

    putPriority($conversation, 'urgent')->assertRedirect()->assertSessionMissing('inertia.flash_data.toast');

    expect($conversation->fresh()->priority)->toBe(ConversationPriority::Urgent)
        ->and(inertiaGet(route('conversations.show', $conversation))->json('props.conversation.priority'))->toBe('urgent');
});

it('refuses unknown or missing values and changes nothing', function () {
    Event::fake([ConversationClosed::class, ConversationReopened::class, ConversationPriorityChanged::class]);
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    DB::table('conversations')->where('id', $conversation->id)->update(['updated_at' => '2026-01-01 10:00:00']);
    $this->actingAs($data['users']['agent']);

    foreach (['critique', '', null] as $value) {
        putPriority($conversation, $value)->assertSessionHasErrors(['priority' => 'Priorité inconnue.']);
    }
    foreach (['archived', 'CLOSED', '', null] as $value) {
        putStatus($conversation, $value)->assertSessionHasErrors(['status' => 'Statut inconnu.']);
    }
    $this->put(route('conversations.priority.update', $conversation), [])->assertSessionHasErrors(['priority' => 'Priorité inconnue.']);
    $this->put(route('conversations.status.update', $conversation), [])->assertSessionHasErrors(['status' => 'Statut inconnu.']);

    $fresh = $conversation->fresh();
    expect($fresh->status)->toBe(ConversationStatus::Open)
        ->and($fresh->priority)->toBe(ConversationPriority::Normal)
        ->and($fresh->updated_at?->format('Y-m-d H:i:s'))->toBe('2026-01-01 10:00:00')
        ->and(ActivityLog::query()->count())->toBe(0);
    Event::assertNothingDispatched();
});

it('follows the R17 matrix on both routes: 403 without the permission', function (string $who, int $status) {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users'][$who]);

    putStatus($conversation, 'closed')->assertStatus($status);
    putPriority($conversation, 'urgent')->assertStatus($status);

    $fresh = $conversation->fresh();
    expect($fresh->status)->toBe($status === 302 ? ConversationStatus::Closed : ConversationStatus::Open)
        ->and($fresh->priority)->toBe($status === 302 ? ConversationPriority::Urgent : ConversationPriority::Normal)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 2 : 0);
})->with('conversation update roles');

it('answers 404 outside the perimeter before validating the value', function () {
    $data = conversationPerimeter();
    $this->actingAs($data['users']['agent']);

    foreach (['L-free', 'N-none'] as $name) {
        putStatus($data['conversations'][$name], 'closed')->assertNotFound();
        putPriority($data['conversations'][$name], 'urgent')->assertNotFound();
        putStatus($data['conversations'][$name], 'archived')->assertNotFound();
        putPriority($data['conversations'][$name], 'critique')->assertNotFound();
    }
    $this->put('/conversations/999999/statut', ['status' => 'closed'])->assertNotFound();
    $this->put('/conversations/999999/priorite', ['priority' => 'urgent'])->assertNotFound();

    expect(ActivityLog::query()->count())->toBe(0)
        ->and($data['conversations']['L-free']->fresh()->status)->toBe(ConversationStatus::Open);
});

it('checks the permission before the perimeter and refuses an anonymous visitor', function () {
    $data = conversationPerimeter();

    putStatus($data['conversations']['S-open'], 'closed')->assertRedirect(route('login'));

    $this->actingAs($data['users']['observer']);
    putStatus($data['conversations']['L-free'], 'closed')->assertForbidden();
    putPriority($data['conversations']['L-free'], 'urgent')->assertForbidden();
});

it('keeps both routes behind the conversations view and update permissions, with PUT', function () {
    foreach (['conversations.status.update', 'conversations.priority.update'] as $name) {
        $route = app('router')->getRoutes()->getByName($name);

        expect($route->gatherMiddleware())->toContain('can:conversations.view', 'can:conversations.update')
            ->and($route->methods())->toContain('PUT');
    }
});

it('tells the detail whether the user may change the status and the priority', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];

    foreach (['observer' => false, 'agent' => true, 'admin' => true, 'supervisor' => true] as $who => $expected) {
        $this->actingAs($data['users'][$who]);
        expect(inertiaGet(route('conversations.show', $conversation))->json('props.conversation.can.update'))->toBe($expected);
    }
});

it('writes one history row per real change and none for a repeated value', function () {
    Queue::fake();
    Event::fake([ConversationClosed::class, ConversationReopened::class, ConversationPriorityChanged::class]);
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($agent);

    storeNote($conversation, ['content' => 'Client rappelé'])->assertRedirect();
    putPriority($conversation, 'urgent');
    putPriority($conversation, 'urgent');
    putStatus($conversation, 'closed');
    putStatus($conversation, 'closed');
    putStatus($conversation, 'open');

    $rows = ActivityLog::query()->orderBy('id')->get();
    expect($rows->map(fn (ActivityLog $row): array => [$row->user_id, $row->action, $row->subject_type, $row->subject_id, $row->details])->all())->toEqual([
        [$agent->id, 'message.note_added', 'message', Message::query()->sole()->id, ['conversation_id' => $conversation->id]],
        [$agent->id, 'conversation.priority_changed', 'conversation', $conversation->id, ['from' => 'normal', 'to' => 'urgent']],
        [$agent->id, 'conversation.closed', 'conversation', $conversation->id, ['from' => 'open', 'to' => 'closed']],
        [$agent->id, 'conversation.reopened', 'conversation', $conversation->id, ['from' => 'closed', 'to' => 'open']],
    ]);
    expect(json_encode(ActivityLog::query()->pluck('details')))->not->toContain('Client rappelé');

    Event::assertDispatchedTimes(ConversationPriorityChanged::class, 1);
    Event::assertDispatchedTimes(ConversationClosed::class, 1);
    Event::assertDispatchedTimes(ConversationReopened::class, 1);
    Event::assertDispatched(ConversationClosed::class, fn (ConversationClosed $event): bool => $event->conversationId === $conversation->id);
});

it('rolls back the change when the history cannot be written', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $this->actingAs($data['users']['agent']);
    $this->mock(ActivityLogger::class)->shouldReceive('record')->andThrow(new RuntimeException('history down'));

    putStatus($conversation, 'closed')->assertStatus(500);
    putPriority($conversation, 'urgent')->assertStatus(500);

    $fresh = $conversation->fresh();
    expect($fresh->status)->toBe(ConversationStatus::Open)->and($fresh->priority)->toBe(ConversationPriority::Normal);
});

it('rereads the value under the lock: the last write wins and a stale instance logs nothing twice', function () {
    $data = conversationPerimeter();
    $agent = $data['users']['agent'];
    $id = $data['conversations']['S-open']->id;
    $first = Conversation::query()->findOrFail($id);
    $second = Conversation::query()->findOrFail($id);

    $status = app(ChangeConversationStatus::class);
    expect($status->handle($agent, $first, ConversationStatus::Closed))->toBeTrue()
        ->and($status->handle($agent, $second, ConversationStatus::Closed))->toBeFalse();

    $priority = app(ChangeConversationPriority::class);
    expect($priority->handle($agent, $first, ConversationPriority::High))->toBeTrue()
        ->and($priority->handle($agent, $second, ConversationPriority::Urgent))->toBeTrue();

    $rows = ActivityLog::query()->orderBy('id')->get();
    expect($rows->pluck('action')->all())->toBe(['conversation.closed', 'conversation.priority_changed', 'conversation.priority_changed'])
        ->and($rows[1]->details)->toEqual(['from' => 'normal', 'to' => 'high'])
        ->and($rows[2]->details)->toEqual(['from' => 'high', 'to' => 'urgent'])
        ->and(Conversation::query()->findOrFail($id)->priority)->toBe(ConversationPriority::Urgent);
});

it('touches neither unread, last message date nor assignment when closing or prioritising', function () {
    $data = conversationPerimeter();
    $conversation = $data['conversations']['L-assigned'];
    $lastMessageAt = now()->subDay()->startOfMinute();
    $conversation->forceFill(['unread_count' => 4, 'last_message_at' => $lastMessageAt])->save();
    $admin = $data['users']['admin'];
    $this->actingAs($admin);

    putStatus($conversation, 'closed')->assertRedirect();
    putPriority($conversation, 'low')->assertRedirect();

    $fresh = $conversation->fresh();
    expect($fresh->unread_count)->toBe(4)
        ->and($fresh->last_message_at?->toIso8601ZuluString())->toBe($lastMessageAt->toIso8601ZuluString())
        ->and($fresh->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and($fresh->team_id)->toBe($data['teams']['Logistique']->id);
});

it('keeps a reply from reopening a closed conversation while an incoming message does, with no history row', function () {
    // File `sync` : la réponse part dans la requête, Telegram est simulé.
    fakeTelegram(['sendMessage' => 'sendMessage.ok']);
    $bot = telegramBotWithSecret();
    receiveTelegramUpdate($bot, 'private_text');
    $conversation = Conversation::query()->sole();
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->actingAs($admin);

    putStatus($conversation, 'closed')->assertRedirect();
    storeReply($conversation)->assertRedirect();
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
    Http::assertSentCount(1);

    receiveTelegramUpdate($bot, 'private_text_second');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Open)
        ->and(ActivityLog::query()->where('action', 'conversation.reopened')->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'conversation.closed')->count())->toBe(1);
});

it('keeps pending and failed replies as they are when closing, and a retry leaves the conversation closed', function () {
    Queue::fake();
    $data = conversationPerimeter();
    $conversation = $data['conversations']['S-open'];
    $agent = $data['users']['agent'];
    $conversation->forceFill(['unread_count' => 2])->save();
    $pending = Message::factory()->for($conversation)->outgoing($agent)->pending()->create();
    $failed = Message::factory()->for($conversation)->outgoing($agent)->failed(SendFailure::BotBlocked)->create();
    $this->actingAs($agent);

    putStatus($conversation, 'closed')->assertRedirect();

    expect($pending->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($failed->fresh()->send_status)->toBe(SendStatus::Failed)
        ->and($conversation->fresh()->unread_count)->toBe(2);

    $this->post(route('conversations.replies.retry', [$conversation, $failed]))->assertRedirect();

    expect($failed->fresh()->send_status)->toBe(SendStatus::Pending)
        ->and($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
});
