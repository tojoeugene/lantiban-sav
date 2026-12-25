<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Relations\Relation;

/*
 * Historique (F18, R21, AD-12) : écrit par `ActivityLogger`, jamais modifié ni
 * supprimé, sans route de lecture avant l'epic suivant.
 */

it('records an action with its author, its subject and the details', function () {
    $user = actingAsRole(RoleName::Agent);
    $conversation = ConversationFactory::new()->create();

    $log = app(ActivityLogger::class)->record($user, ActivityAction::MessageSent, $conversation, ['conversation_id' => $conversation->id]);

    $row = ActivityLog::query()->findOrFail($log->id);
    expect($row->user_id)->toBe($user->id)
        ->and($row->action)->toBe('message.sent')
        ->and($row->subject_type)->toBe('conversation')
        ->and($row->subject_id)->toBe($conversation->id)
        ->and($row->details)->toBe(['conversation_id' => $conversation->id])
        ->and($row->created_at->diffInSeconds(now(), true))->toBeLessThan(5);
});

it('stores null details when there are none and accepts a missing author', function () {
    $message = Message::factory()->create();

    $log = app(ActivityLogger::class)->record(null, ActivityAction::MessageRetried, $message);

    $row = ActivityLog::query()->findOrFail($log->id);
    expect($row->user_id)->toBeNull()
        ->and($row->action)->toBe('message.retried')
        ->and($row->subject_type)->toBe('message')
        ->and($row->details)->toBeNull();
});

it('names its subjects by a stable alias, never by a class name', function () {
    expect(Relation::morphMap())->toBe([
        'conversation' => Conversation::class,
        'customer' => Customer::class,
        'message' => Message::class,
        'participant' => TelegramParticipant::class,
        'ticket' => Ticket::class,
    ]);
});

it('refuses to update or delete a row', function () {
    $message = Message::factory()->create();
    $log = app(ActivityLogger::class)->record(null, ActivityAction::MessageSent, $message, ['conversation_id' => 1]);

    expect(fn () => $log->forceFill(['action' => 'message.retried'])->save())->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(fn () => $log->fresh()->forceFill(['details' => ['conversation_id' => 2]])->save())->toThrow(LogicException::class)
        ->and(fn () => $log->fresh()->delete())->toThrow(LogicException::class);

    $row = ActivityLog::query()->findOrFail($log->id);
    expect($row->action)->toBe('message.sent')
        ->and($row->details)->toBe(['conversation_id' => 1]);
});

it('exposes no route to read or change the history', function () {
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        expect($route->uri())->not->toContain('activity')->not->toContain('historique');
    }
});

it('knows exactly the history actions of the replies, notes, status, priority, assignments, customers and tickets', function () {
    expect(array_map(fn (ActivityAction $action): string => $action->value, ActivityAction::cases()))
        ->toBe([
            'message.sent',
            'message.retried',
            'message.note_added',
            'conversation.closed',
            'conversation.reopened',
            'conversation.priority_changed',
            'conversation.assigned',
            'customer.created',
            'customer.updated',
            'customer.identity_linked',
            'customer.identity_unlinked',
            'ticket.created',
            'ticket.assigned',
            'ticket.messages_added',
            'ticket.updated',
            'ticket.status_changed',
            'ticket.comment_added',
            'conversation.tag_added',
            'conversation.tag_removed',
            'customer.tag_added',
            'customer.tag_removed',
            'participant.tag_added',
            'participant.tag_removed',
            'ticket.tag_added',
            'ticket.tag_removed',
        ]);
});
