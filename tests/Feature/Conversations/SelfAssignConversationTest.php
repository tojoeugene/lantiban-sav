<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Conversations\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * « M'affecter » une conversation (F11, R16, R17, Q61 §3).
 */

it('lets a team member take a free conversation, keeping its team (E05-REQ-02)', function () {
    Event::fake([ConversationAssigned::class]);
    $data = assignmentPerimeter();
    $hery = $data['users']['agent'];
    $support = $data['teams']['Support'];
    $conversation = $data['conversations']['F'];
    $this->actingAs($hery);

    takeConversation($conversation)
        ->assertRedirect(route('conversations.show', $conversation))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Conversation affectée à Hery R.']);

    expect($conversation->fresh()->assigned_user_id)->toBe($hery->id)
        ->and($conversation->fresh()->team_id)->toBe($support->id)
        ->and(assignmentLines($conversation)->sole()->user_id)->toBe($hery->id)
        ->and(ActivityLog::query()->sole()->details)->toEqual([
            'team_id' => $support->id,
            'user_id' => $hery->id,
            'from' => ['team_id' => $support->id, 'user_id' => null],
        ]);
    Event::assertDispatchedTimes(ConversationAssigned::class, 1);
});

it('refuses the second taker and shows who has it (E05-REQ-02)', function () {
    $data = assignmentPerimeter();
    $conversation = $data['conversations']['F'];
    $this->actingAs($data['users']['agent']);
    takeConversation($conversation)->assertSessionHasNoErrors();

    // La confirmation du premier preneur reste en session tant que sa page n'est pas lue.
    $this->flushSession();
    $this->actingAs($data['users']['fanja']);
    takeConversation($conversation)
        ->assertSessionHasErrors(['assignment' => 'Cette conversation est déjà affectée à Hery R.'])
        ->assertSessionMissing('inertia.flash_data.toast');

    expect($conversation->fresh()->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and(assignmentLines($conversation))->toHaveCount(1)
        ->and(ActivityLog::query()->count())->toBe(1)
        ->and(inertiaGet(route('conversations.show', $conversation))->json('props.conversation.assignee.name'))->toBe('Hery R.');
});

it('asks for the permission and the membership of the team (E05-REQ-02)', function (string $who, string $target, bool $joinsSupport, int $status) {
    $data = assignmentPerimeter();
    $user = $data['users'][$who];
    $conversation = $data['conversations'][$target];

    if ($joinsSupport) {
        $data['teams']['Support']->members()->attach($user->id);
    }

    $this->actingAs($user);
    $detail = inertiaGet(route('conversations.show', $conversation));

    // L'intervenant n'ouvre pas la conversation : aucun bouton.
    expect($detail->status() === 200 && $detail->json('props.conversation.can.selfAssign'))->toBe($status === 302);

    takeConversation($conversation)->assertStatus($status);

    expect(assignmentLines($conversation))->toHaveCount($status === 302 ? 1 : 0)
        ->and(ActivityLog::query()->count())->toBe($status === 302 ? 1 : 0);
})->with([
    'supervisor' => ['supervisor', 'F', false, 302],
    'agent' => ['agent', 'F', false, 302],
    'administrator outside the team' => ['admin', 'F', false, 403],
    'observer' => ['observer', 'F', false, 403],
    'intervenant' => ['intervenant', 'F', false, 403],
    'administrator member of the team' => ['admin', 'F', true, 302],
    'administrator, conversation without team' => ['admin', 'N', false, 403],
]);

it('rechecks the perimeter, the team and the assignee on the locked conversation (E05-REQ-02, Q70)', function (string $team, ?string $assignee, string $exception) {
    $data = assignmentPerimeter();
    $hery = $data['users']['agent'];
    $stale = Conversation::query()->findOrFail($data['conversations']['F']->id);
    $teamId = $data['teams'][$team]->id;
    $assigneeId = $assignee === null ? null : $data['users'][$assignee]->id;
    Conversation::query()->whereKey($stale->id)->update(['team_id' => $teamId, 'assigned_user_id' => $assigneeId]);

    expect(fn () => app(AssignmentService::class)->selfAssignConversation($hery, $stale))->toThrow($exception);

    expect($stale->fresh()->team_id)->toBe($teamId)
        ->and($stale->fresh()->assigned_user_id)->toBe($assigneeId)
        ->and(assignmentLines($stale))->toHaveCount(0)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'moved to another team' => ['Logistique', null, ModelNotFoundException::class],
    'visible as assignee only' => ['Logistique', 'agent', AuthorizationException::class],
    'taken by a colleague' => ['Support', 'fanja', ValidationException::class],
]);

it('names the refusal under `assignment` for a stale model taken by a colleague (E05-REQ-02)', function () {
    $data = assignmentPerimeter();
    $stale = Conversation::query()->findOrFail($data['conversations']['F']->id);
    Conversation::query()->whereKey($stale->id)->update(['assigned_user_id' => $data['users']['fanja']->id]);

    try {
        app(AssignmentService::class)->selfAssignConversation($data['users']['agent'], $stale);
        $this->fail('The second taker was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['assignment' => ['Cette conversation est déjà affectée à Fanja.']]);
    }
});

it('offers « M\'affecter » to nobody once the conversation has an assignee (E05-REQ-02)', function (string $who) {
    $data = assignmentPerimeter();
    $this->actingAs($data['users'][$who]);

    $can = inertiaGet(route('conversations.show', $data['conversations']['C']))->assertOk()->json('props.conversation.can');

    expect($can['selfAssign'])->toBeFalse();
})->with([
    'team member' => ['fanja'],
    'the assignee' => ['agent'],
]);
