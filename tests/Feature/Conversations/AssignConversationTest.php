<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Models\ConversationAssignment;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * « Affecter » une conversation (F11, F18, R16, R17, Q61, Q70).
 */

/**
 * Rien n'a été écrit sur `C` : sa seule ligne ouverte, aucun historique.
 */
function expectUntouched(array $data): void
{
    $conversation = $data['conversations']['C']->fresh();

    expect($conversation->team_id)->toBe($data['teams']['Support']->id)
        ->and($conversation->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and(assignmentLines($conversation))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
}

it('transfers a conversation to another team and agent and keeps both lines (E05-REQ-01, E05-REQ-05)', function () {
    Event::fake([ConversationAssigned::class]);
    $data = assignmentPerimeter();
    ['lina' => $lina, 'lova' => $lova, 'agent' => $hery] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $conversation = $data['conversations']['C'];
    $this->actingAs($lina);

    putAssignment($conversation, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])
        ->assertRedirect(route('conversations.show', $conversation))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Conversation affectée à Lova.']);

    $props = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.conversation');
    expect($props['team']['name'])->toBe('Logistique')
        ->and($props['assignee']['name'])->toBe('Lova');

    [$old, $new] = assignmentLines($conversation)->all();
    expect(assignmentLines($conversation))->toHaveCount(2)
        ->and($old->unassigned_at?->equalTo($new->assigned_at))->toBeTrue()
        ->and($new->unassigned_at)->toBeNull()
        ->and([$new->team_id, $new->user_id, $new->assigned_by])->toBe([$logistique->id, $lova->id, $lina->id]);

    $log = ActivityLog::query()->sole();
    expect([$log->user_id, $log->action, $log->subject_type, $log->subject_id])->toBe([$lina->id, 'conversation.assigned', 'conversation', $conversation->id])
        ->and($log->details)->toEqual([
            'team_id' => $logistique->id,
            'user_id' => $lova->id,
            'from' => ['team_id' => $support->id, 'user_id' => $hery->id],
        ]);

    Event::assertDispatchedTimes(ConversationAssigned::class, 1);
    Event::assertDispatched(ConversationAssigned::class, fn (ConversationAssigned $event): bool => [
        $event->conversationId, $event->byUserId, $event->fromTeamId, $event->fromUserId, $event->toTeamId, $event->toUserId,
    ] === [$conversation->id, $lina->id, $support->id, $hery->id, $logistique->id, $lova->id]);
});

it('assigns a team without an agent and names the team (E05-REQ-01)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['C'];
    $this->actingAs($data['users']['supervisor']);

    putAssignment($conversation, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Conversation affectée à Support.']);

    expect($conversation->fresh()->assigned_user_id)->toBeNull()
        ->and($conversation->fresh()->team_id)->toBe($data['teams']['Support']->id);
});

it('changes neither status, priority, unread count, last message nor the linked ticket (E05-REQ-01)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['C'];
    Conversation::query()->whereKey($conversation->id)->update([
        'status' => ConversationStatus::Closed,
        'priority' => ConversationPriority::High,
        'unread_count' => 3,
        'last_message_at' => now()->subDay(),
    ]);
    $ticket = Ticket::factory()->forConversation($conversation)->inTeam($data['teams']['Support'])->create();
    $ticketRow = (array) DB::table('tickets')->find($ticket->id);
    $before = $conversation->fresh();
    $this->actingAs($data['users']['lina']);
    $this->travel(5)->minutes();

    putAssignment($conversation, ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => $data['users']['lova']->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    $after = $conversation->fresh();
    expect($after->team_id)->toBe($data['teams']['Logistique']->id)
        ->and($after->status)->toBe(ConversationStatus::Closed)
        ->and($after->priority)->toBe(ConversationPriority::High)
        ->and($after->unread_count)->toBe(3)
        ->and($after->last_message_at?->equalTo($before->last_message_at))->toBeTrue()
        ->and((array) DB::table('tickets')->find($ticket->id))->toBe($ticketRow);
});

it('writes a first line without a previous assignee, and without `from` for a conversation without team (E05-REQ-01)', function () {
    $data = assignmentPerimeter();
    ['Support' => $support] = $data['teams'];
    ['F' => $free, 'N' => $unrouted] = $data['conversations'];

    $this->actingAs($data['users']['supervisor']);
    putAssignment($free, ['team_id' => $support->id, 'assigned_user_id' => $data['users']['fanja']->id])->assertSessionHasNoErrors();
    $this->actingAs($data['users']['admin']);
    putAssignment($unrouted, ['team_id' => $support->id, 'assigned_user_id' => null])->assertRedirect()->assertSessionHasNoErrors();

    expect(assignmentLines($free))->toHaveCount(1)
        ->and(assignmentLines($unrouted))->toHaveCount(1)
        ->and(ActivityLog::query()->where('subject_id', $free->id)->sole()->details['from'])->toEqual(['team_id' => $support->id, 'user_id' => null])
        ->and(ActivityLog::query()->where('subject_id', $unrouted->id)->sole()->details)->not->toHaveKey('from');
});

it('offers the teams of the rights with their active members who can reply (E05-REQ-01)', function (string $who, array $teams) {
    $data = assignmentPerimeter();
    Team::query()->create(['name' => 'Direction']);
    $this->actingAs($data['users'][$who]);

    $options = inertiaGet(route('conversations.show', $data['conversations']['F']))->assertOk()->json('props.assignmentTeams');

    expect(array_column($options, 'name'))->toBe($teams);

    $members = [
        'Direction' => [],
        'Logistique' => ['Lina', 'Lova'],
        'Support' => ['Fanja', 'Hery R.', 'Lina', 'Sophie Superviseur'],
    ];

    foreach ($options as $option) {
        expect(array_column($option['members'], 'name'))->toBe($members[$option['name']]);
    }
})->with([
    'supervisor of one team' => ['supervisor', ['Support']],
    'supervisor of two teams' => ['lina', ['Logistique', 'Support']],
    'administrator' => ['admin', ['Direction', 'Logistique', 'Support']],
    'agent' => ['agent', []],
]);

it('refuses an agent outside the chosen team (E05-REQ-03)', function (Closure $assignee) {
    $data = assignmentPerimeter();
    $this->actingAs($data['users']['lina']);

    putAssignment($data['conversations']['C'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $assignee($data)])
        ->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);

    expectUntouched($data);
})->with([
    'member of another team' => [fn (array $data): int => $data['users']['lova']->id],
    'deactivated member' => [fn (array $data): int => $data['users']['ancien']->id],
    'unknown id' => [fn (array $data): int => 999_999],
]);

it('refuses a member who cannot reply (E05-REQ-03)', function (string $who) {
    $data = assignmentPerimeter();
    $this->actingAs($data['users']['lina']);

    putAssignment($data['conversations']['C'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users'][$who]->id])
        ->assertSessionHasErrors(['assigned_user_id' => 'Cet agent ne peut pas traiter les conversations.']);

    expectUntouched($data);
})->with(['observer', 'intervenant']);

it('follows the role matrix, before any validation (E05-REQ-04)', function (string $who, int $status) {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['F'];
    $this->actingAs($data['users'][$who]);

    if ($status === 403) {
        putAssignment($conversation, ['team_id' => 'abc', 'assigned_user_id' => 'abc'])->assertForbidden();
    }

    putAssignment($conversation, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users']['fanja']->id])
        ->assertStatus($status);

    expect(assignmentLines($conversation))->toHaveCount($status === 302 ? 1 : 0)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 1 : 0)
        ->and($conversation->fresh()->assigned_user_id)->toBe($status === 302 ? $data['users']['fanja']->id : null);
})->with([
    'admin' => ['admin', 302],
    'supervisor' => ['supervisor', 302],
    'agent' => ['agent', 403],
    'observer' => ['observer', 403],
    'intervenant' => ['intervenant', 403],
]);

it('refuses a team that is not the supervisor\'s (E05-REQ-04)', function () {
    $data = assignmentPerimeter();
    $this->actingAs($data['users']['supervisor']);

    putAssignment($data['conversations']['C'], ['team_id' => $data['teams']['Logistique']->id, 'assigned_user_id' => null])
        ->assertSessionHasErrors(['team_id' => 'Choisissez une de vos équipes.']);

    expectUntouched($data);
});

it('refuses a supervisor who only sees the conversation as its assignee (E05-REQ-04)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['L-free'];
    Conversation::query()->whereKey($conversation->id)->update(['assigned_user_id' => $data['users']['supervisor']->id]);
    $this->actingAs($data['users']['supervisor']);

    $can = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props.conversation.can');
    expect($can['assign'])->toBeFalse()
        ->and($can['selfAssign'])->toBeFalse();

    putAssignment($conversation, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null])->assertForbidden();

    expect($conversation->fresh()->team_id)->toBe($data['teams']['Logistique']->id)
        ->and(assignmentLines($conversation))->toHaveCount(0);
});

it('answers 404 outside the perimeter, after the permission (E05-REQ-04)', function () {
    $data = assignmentPerimeter();
    $foreign = $data['conversations']['L-free'];
    $body = ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => null];

    $this->actingAs($data['users']['supervisor']);
    putAssignment($foreign, $body)->assertNotFound();
    $this->put('/conversations/999999/affectation', $body)->assertNotFound();
    $this->post('/conversations/999999/affectation/moi')->assertNotFound();
    $this->actingAs($data['users']['agent']);
    takeConversation($data['conversations']['N'])->assertNotFound();
    $this->actingAs($data['users']['fanja']);
    takeConversation($foreign)->assertNotFound();
    putAssignment($foreign, $body)->assertForbidden();

    expect(ConversationAssignment::query()->where('conversation_id', $foreign->id)->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('refuses bad input under its field (E05-REQ-04)', function (Closure $body, string $field, string $message) {
    $data = assignmentPerimeter();
    $this->actingAs($data['users']['lina']);

    putAssignment($data['conversations']['C'], $body($data['teams']['Support']->id))
        ->assertSessionHasErrors([$field => $message]);

    expectUntouched($data);
})->with([
    'no team' => [fn (int $team): array => ['assigned_user_id' => null], 'team_id', 'Choisissez une équipe.'],
    'team not a number' => [fn (int $team): array => ['team_id' => 'abc'], 'team_id', 'Choisissez une équipe.'],
    'unknown team' => [fn (int $team): array => ['team_id' => 999_999], 'team_id', 'Choisissez une équipe.'],
    'agent not a number' => [fn (int $team): array => ['team_id' => $team, 'assigned_user_id' => 'abc'], 'assigned_user_id', "Cet agent n'appartient pas à l'équipe choisie."],
    'agent as a list' => [fn (int $team): array => ['team_id' => $team, 'assigned_user_id' => []], 'assigned_user_id', "Cet agent n'appartient pas à l'équipe choisie."],
]);

it('writes nothing for a request that changes nothing, even if the agent can no longer be chosen (E05-REQ-05)', function () {
    Event::fake([ConversationAssigned::class]);
    $data = assignmentPerimeter();
    $hery = $data['users']['agent'];
    $support = $data['teams']['Support'];
    $conversation = $data['conversations']['C'];
    $updatedAt = $conversation->fresh()->updated_at;
    $same = ['team_id' => $support->id, 'assigned_user_id' => $hery->id];
    $this->travel(5)->minutes();

    $expectSilent = function () use ($conversation, $same): void {
        putAssignment($conversation, $same)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('inertia.flash_data.toast');
    };

    $this->actingAs($data['users']['lina']);
    $expectSilent();
    $hery->forceFill(['is_active' => false])->save();
    $expectSilent();
    $hery->forceFill(['is_active' => true])->save();
    $support->members()->detach($hery->id);
    $expectSilent();
    $support->members()->attach($hery->id);

    $this->actingAs($hery);
    takeConversation($conversation)
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('inertia.flash_data.toast');

    expectUntouched($data);
    expect($conversation->fresh()->updated_at?->equalTo($updatedAt))->toBeTrue();
    Event::assertNotDispatched(ConversationAssigned::class);
});

it('records the value it replaces, even with a model loaded before (E05-REQ-05)', function () {
    $data = assignmentPerimeter();
    ['lina' => $lina, 'fanja' => $fanja, 'lova' => $lova] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    $stale = Conversation::query()->findOrFail($data['conversations']['F']->id);
    $service = app(AssignmentService::class);

    expect($service->assignConversation($lina, $stale, $support, $fanja->id))->toBeTrue()
        ->and($service->assignConversation($lina, $stale, $logistique, $lova->id))->toBeTrue();

    [$first, $second] = assignmentLines($stale)->all();
    expect(assignmentLines($stale))->toHaveCount(2)
        ->and($first->unassigned_at?->equalTo($second->assigned_at))->toBeTrue()
        ->and($second->unassigned_at)->toBeNull()
        ->and(ActivityLog::query()->orderByDesc('id')->firstOrFail()->details['from'])->toEqual(['team_id' => $support->id, 'user_id' => $fanja->id]);
});

it('rechecks the perimeter and the rights on the locked conversation (E05-REQ-05, Q70)', function (bool $assignedToHer, string $exception) {
    $data = assignmentPerimeter();
    $sophie = $data['users']['supervisor'];
    $stale = Conversation::query()->findOrFail($data['conversations']['C']->id);
    Conversation::query()->whereKey($stale->id)->update([
        'team_id' => $data['teams']['Logistique']->id,
        'assigned_user_id' => $assignedToHer ? $sophie->id : $data['users']['lova']->id,
    ]);

    expect(fn () => app(AssignmentService::class)->assignConversation($sophie, $stale, $data['teams']['Support'], null))
        ->toThrow($exception);

    expect($stale->fresh()->team_id)->toBe($data['teams']['Logistique']->id)
        ->and(assignmentLines($stale))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'left the perimeter' => [false, ModelNotFoundException::class],
    'visible as assignee only' => [true, AuthorizationException::class],
]);

it('keeps one open line per conversation in the database (E05-REQ-05)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['C'];

    try {
        ConversationAssignment::query()->create([
            'conversation_id' => $conversation->id,
            'team_id' => $data['teams']['Support']->id,
            'user_id' => null,
            'assigned_by' => $data['users']['lina']->id,
            'assigned_at' => now(),
        ]);
        $this->fail('A second open line was accepted.');
    } catch (QueryException $exception) {
        expect($exception->getCode())->toBe('23505');
    }
});

it('rolls everything back together and dispatches nothing (E05-REQ-05, AD-12)', function () {
    Event::fake([ConversationAssigned::class]);
    $data = assignmentPerimeter();
    $lina = $data['users']['lina'];
    $conversation = $data['conversations']['C'];
    $logistique = $data['teams']['Logistique'];

    DB::beginTransaction();
    app(AssignmentService::class)->assignConversation($lina, $conversation, $logistique, $data['users']['lova']->id);
    DB::rollBack();

    expectUntouched($data);
    Event::assertNotDispatched(ConversationAssigned::class);

    $this->mock(ActivityLogger::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('log unavailable'));

    expect(fn () => app(AssignmentService::class)->assignConversation($lina, $conversation, $logistique, $data['users']['lova']->id))
        ->toThrow(RuntimeException::class, 'log unavailable');

    expectUntouched($data);
    expect(assignmentLines($conversation)->sole()->unassigned_at)->toBeNull();
    Event::assertNotDispatched(ConversationAssigned::class);
});

it('transfers, keeps the history and refuses the wrong agent, the late taker and the observer (story verify)', function () {
    $data = assignmentPerimeter();
    ['lina' => $lina, 'lova' => $lova, 'agent' => $hery, 'fanja' => $fanja, 'observer' => $observer] = $data['users'];
    ['Support' => $support, 'Logistique' => $logistique] = $data['teams'];
    ['C' => $conversation, 'F' => $free] = $data['conversations'];

    $this->actingAs($lina);
    putAssignment($conversation, ['team_id' => $logistique->id, 'assigned_user_id' => $fanja->id])
        ->assertSessionHasErrors('assigned_user_id');
    putAssignment($conversation, ['team_id' => $logistique->id, 'assigned_user_id' => $lova->id])
        ->assertSessionHasNoErrors();

    $props = inertiaGet(route('conversations.show', $conversation))->assertOk()->json('props');
    expect($props['conversation']['team']['name'])->toBe('Logistique')
        ->and($props['conversation']['assignee']['name'])->toBe('Lova')
        ->and($props['conversationHistory'][0]['sentence'])->toBe('a réaffecté la conversation de Support · Hery R. à Logistique · Lova')
        ->and(assignmentLines($conversation)->pluck('user_id')->all())->toBe([$hery->id, $lova->id]);

    $this->actingAs($hery);
    takeConversation($free)->assertSessionHasNoErrors();
    $this->actingAs($fanja);
    takeConversation($free)->assertSessionHasErrors(['assignment' => 'Cette conversation est déjà affectée à Hery R.']);

    $this->actingAs($observer);
    putAssignment($free, ['team_id' => $support->id])->assertForbidden();
    takeConversation($free)->assertForbidden();
});
