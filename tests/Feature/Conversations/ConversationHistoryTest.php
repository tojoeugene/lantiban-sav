<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Tickets\Models\Ticket;
use Carbon\CarbonImmutable;

/*
 * « Historique » d'une conversation (F18, Q61 §8, Q70 §7).
 */

/**
 * @return list<array{id: int, author: string|null, sentence: string, at: string}>
 */
function conversationHistory(Conversation $conversation): array
{
    return inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.conversationHistory');
}

it('tells the assignments, status and priority changes, newest first (E05-REQ-06)', function () {
    $data = assignmentPerimeter();
    ['F' => $free, 'C' => $assigned] = $data['conversations'];
    $this->travelTo(CarbonImmutable::parse('2026-03-01 09:00:00 UTC'));

    $this->actingAs($data['users']['agent']);
    expect(conversationHistory($free))->toBe([]);
    takeConversation($free);
    putStatus($free, 'closed');
    putStatus($free, 'open');

    $history = conversationHistory($free);
    expect(array_column($history, 'sentence'))->toBe([
        'a rouvert la conversation',
        'a fermé la conversation',
        'a affecté la conversation à Support · Hery R.',
    ])
        ->and(array_column($history, 'author'))->toBe(['Hery R.', 'Hery R.', 'Hery R.'])
        ->and($history[0]['at'])->toBe('2026-03-01T09:00:00Z');

    $this->actingAs($data['users']['lina']);
    putAssignment($assigned, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $data['users']['lova']->id]);
    putPriority($assigned, 'high');
    putAssignment($assigned, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null]);
    putAssignment($assigned, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null]);

    expect(array_column(conversationHistory($assigned), 'sentence'))->toBe([
        // Sans responsable : pas une réaffectation.
        'a affecté la conversation à Logistique',
        'a réaffecté la conversation de Logistique · Lova à Support',
        'a changé la priorité de Normale à Haute',
        'a réaffecté la conversation de Support · Hery R. à Logistique · Lova',
    ]);
});

it('keeps the 50 newest actions of the conversation only and skips what it cannot tell (E05-REQ-06)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['F'];
    $logger = app(ActivityLogger::class);
    $ids = [];

    for ($i = 0; $i < 55; $i++) {
        $ids[] = $logger->record($data['users']['agent'], ActivityAction::ConversationClosed, $conversation)->id;
    }

    $ticket = new Ticket;
    $ticket->id = $conversation->id;
    $logger->record($data['users']['agent'], ActivityAction::TicketCreated, $ticket);
    $this->actingAs($data['users']['agent']);

    expect(array_column(conversationHistory($conversation), 'id'))->toBe(array_reverse(array_slice($ids, -50)));

    $unknown = new ActivityLog;
    $unknown->forceFill([
        'user_id' => null,
        'action' => 'conversation.unknown',
        'subject_type' => 'conversation',
        'subject_id' => $conversation->id,
    ])->save();

    expect(array_column(conversationHistory($conversation), 'id'))->toBe(array_reverse(array_slice($ids, -49)));
});
