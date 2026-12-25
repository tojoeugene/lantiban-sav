<?php

use App\Domain\Assignments\Events\ConversationAssigned;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Realtime\BroadcastRealtimeEvents;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Events\Dispatcher;

// INV-7 : l'équipe et le responsable d'une conversation ne s'écrivent que par
// le service d'affectation, hors l'équipe par défaut posée à la réception (R26).

it('names the assignment tables and models only under app/Domain/Assignments (INV-7)', function () {
    $offenders = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Domain/Assignments/')
            && preg_match('/\b(conversation_assignments|ConversationAssignment|TicketAssignment)\b/', $source) === 1,
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($offenders)->toBe([]);
});

it('writes team_id and assigned_user_id only in the assignment service and at reception (INV-7, R26)', function () {
    $writes = '/[\'"](team_id|assigned_user_id)[\'"]\s*=>|->(team_id|assigned_user_id)\s*(\?\?)?=(?![=>])/';

    // Le motif attrape d'abord des fautifs, et laisse passer les lectures.
    foreach ([
        "\$conversation->update(['team_id' => 1]);",
        '$conversation->forceFill(["assigned_user_id" => null]);',
        '$conversation->team_id = 1;',
        '$conversation?->assigned_user_id ??= 1;',
    ] as $offender) {
        expect(preg_match($writes, $offender))->toBe(1, $offender);
    }

    foreach (['if ($conversation->team_id === null) {', 'fn ($c) => $c->assigned_user_id == 1', "'teamId' => \$conversation->team_id,"] as $read) {
        expect(preg_match($writes, $read))->toBe(0, $read);
    }

    $writers = array_keys(array_filter(
        appSources(),
        fn (string $source, string $path): bool => ! str_starts_with($path, 'app/Http/Requests/')
            && preg_match($writes, $source) === 1,
        ARRAY_FILTER_USE_BOTH,
    ));
    sort($writers);

    expect($writers)->toBe([
        'app/Domain/Assignments/AssignmentService.php',
        'app/Domain/Conversations/Actions/FindOrCreateConversation.php',
    ])->and((new Conversation)->isFillable('assigned_user_id'))->toBeFalse();
});

it('dispatches ConversationAssigned after commit, with ids only, and broadcasts it (AD-4, Q63)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);
    $types = array_map(
        fn (ReflectionParameter $parameter): string => ltrim((string) $parameter->getType(), '?'),
        (new ReflectionClass(ConversationAssigned::class))->getConstructor()?->getParameters() ?? [],
    );

    expect(class_implements(ConversationAssigned::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys($listened))->toContain(ConversationAssigned::class)
        ->and(array_unique($types))->toBe(['int']);
});

it('dispatches TicketAssigned after commit, with ids only, and broadcasts it (AD-4, Q63)', function () {
    $listened = (new BroadcastRealtimeEvents)->subscribe(new Dispatcher);
    $types = array_map(
        fn (ReflectionParameter $parameter): string => ltrim((string) $parameter->getType(), '?'),
        (new ReflectionClass(TicketAssigned::class))->getConstructor()?->getParameters() ?? [],
    );

    expect(class_implements(TicketAssigned::class))->toContain(ShouldDispatchAfterCommit::class)
        ->and(array_keys($listened))->toContain(TicketAssigned::class)
        ->and(array_unique($types))->toBe(['int']);
});

it('decides assignment rights from permissions and perimeter, without role names (INV-1)', function (string $file) {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/app/'.$file))->not->toContain('RoleName');
})->with([
    'Domain/Assignments/AssignmentRights.php',
    'Domain/Assignments/AssignmentService.php',
    'Domain/Assignments/Queries/AssignableConversationTeams.php',
    'Http/Requests/Conversations/AssignConversationRequest.php',
    'Domain/Assignments/Queries/AssignableTeams.php',
    'Domain/Tickets/Queries/TeamWorkload.php',
    'Http/Controllers/WorkloadController.php',
    'Http/Requests/Tickets/AssignTicketRequest.php',
    'Http/Controllers/AssignTicketController.php',
    'Policies/TicketPolicy.php',
]);

it('offers « Charge de l\'équipe » in the navigation only with workload.view (E05-REQ-52)', function () {
    $sidebar = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/AppSidebar.vue');

    expect($sidebar)->toMatch('/href: workload\(\),\s+icon: ChartColumn,\s+permission: Permission\.WorkloadView,/');
});
