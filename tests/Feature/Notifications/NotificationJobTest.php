<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Actions\CreateNotification;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Realtime\Events\NotificationSignal;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Jobs\Notifications\CreateUserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * Le job d'un destinataire (E05-REQ-16, Q72) : accès vérifié, une seule ligne,
 * jamais un échec pour l'action d'origine, des identifiants seulement.
 */

beforeEach(function () {
    resetTicketNumbers();
    Event::fake([NotificationSignal::class]);
});

/**
 * Jobs mis en file sans être exécutés, dans l'ordre.
 *
 * @return list<CreateUserNotification>
 */
function queuedNotificationJobs(): array
{
    return array_values(Bus::dispatched(CreateUserNotification::class)->all());
}

function runNotificationJob(CreateUserNotification $job): void
{
    app()->call([$job, 'handle']);
}

/**
 * Entrées « Notification creation failed » du journal.
 *
 * @param  ArrayObject<int, MessageLogged>  $logged
 * @return list<MessageLogged>
 */
function notificationWarnings(ArrayObject $logged): array
{
    return array_values(array_filter($logged->getArrayCopy(), fn (MessageLogged $log): bool => $log->message === 'Notification creation failed'));
}

it('queues an id-only job on the default queue, three attempts (Q72)', function () {
    $data = assignmentTickets();
    Bus::fake([CreateUserNotification::class]);
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users']['fanja']->id]);

    [$job] = queuedNotificationJobs();
    expect(queuedNotificationJobs())->toHaveCount(1)
        ->and([$job->queue, $job->tries, $job->backoff, $job->timeout])->toBe(['default', 3, [5, 30], 30])
        ->and([$job->userId, $job->type, $job->data])->toBe([
            $data['users']['fanja']->id,
            NotificationType::TicketAssigned,
            ['ticket_id' => $data['tickets']['F']->id, 'by_user_id' => $data['users']['supervisor']->id],
        ])
        ->and(Str::isUuid($job->eventId))->toBeTrue();
});

it('writes nothing for a recipient deactivated before the job runs (E05-REQ-16)', function () {
    $data = assignmentTickets();
    Bus::fake([CreateUserNotification::class]);
    $this->actingAs($data['users']['supervisor']);
    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users']['fanja']->id]);

    $data['users']['fanja']->forceFill(['is_active' => false])->save();
    array_map(runNotificationJob(...), queuedNotificationJobs());

    expect(Notification::query()->count())->toBe(0);
    Event::assertNotDispatched(NotificationSignal::class);
});

it('writes nothing for a recipient who lost access before the job runs (E05-REQ-16)', function (string $element, string $loss) {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    $support = $data['teams']['Support'];
    Bus::fake([CreateUserNotification::class]);
    $this->actingAs($sophie);

    // Perte d'équipe : l'ancien responsable Hery ; perte du droit : Fanja, responsable.
    $element === 'ticket'
        ? putTicketAssignment($data['tickets']['T'], ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertSessionHasNoErrors()
        : putAssignment($data['conversations']['C'], ['team_id' => $support->id, 'assigned_user_id' => $fanja->id])->assertSessionHasNoErrors();

    $loser = $loss === 'team' ? $hery : $fanja;

    if ($loss === 'team') {
        $support->members()->detach($hery->id);
    } else {
        $fanja->forceFill(['role_id' => Role::idFor(RoleName::Intervenant)])->save();
    }

    array_map(runNotificationJob(...), queuedNotificationJobs());

    expect(notificationTypes($loser))->toBe([]);
})->with([
    'ticket, left the team' => ['ticket', 'team'],
    'conversation, left the team' => ['conversation', 'team'],
    'conversation, role without conversations.view' => ['conversation', 'role'],
]);

it('writes a row if and only if visibleTo returns the element, for every type and role (E05-REQ-16)', function (RoleName $role, string $where) {
    $data = assignmentTickets();
    $team = $data['teams'][$where === 'inside' ? 'Support' : 'Logistique'];
    $user = User::factory()->withRole($role)->create();
    $data['teams']['Support']->members()->attach($user);
    $ticket = openTicket($data['users']['supervisor'], $team);
    $conversation = $data['conversations']['F'];
    $conversation->forceFill(['team_id' => $team->id])->save();

    foreach (NotificationType::cases() as $type) {
        $element = $type->concernsConversation() ? $conversation : $ticket;
        $visible = $element->newQuery()->visibleTo($user)->whereKey($element->getKey())->exists();
        $global = $role === RoleName::Admin;
        $expected = $global || ($where === 'inside' && (! $type->concernsConversation() || $role !== RoleName::Intervenant));

        app(CreateNotification::class)->handle((string) Str::uuid(), $user->id, $type, [$type->elementKey() => $element->getKey(), 'by_user_id' => 1]);

        expect($visible)->toBe($expected, $type->value)
            ->and(Notification::query()->where('user_id', $user->id)->where('type', $type->value)->exists())->toBe($expected, $type->value);
    }
})->with(RoleName::cases())->with(['inside', 'outside']);

it('succeeds without writing when the element or the user is missing (E05-REQ-16)', function () {
    $data = assignmentTickets();
    $fanja = $data['users']['fanja'];

    CreateUserNotification::dispatchSync((string) Str::uuid(), $fanja->id, NotificationType::TicketAssigned, ['ticket_id' => 999999, 'by_user_id' => 1]);
    CreateUserNotification::dispatchSync((string) Str::uuid(), $fanja->id, NotificationType::ConversationAssigned, ['conversation_id' => 999999, 'by_user_id' => 1]);
    CreateUserNotification::dispatchSync((string) Str::uuid(), 999999, NotificationType::TicketAssigned, ['ticket_id' => $data['tickets']['T']->id, 'by_user_id' => 1]);

    expect(Notification::query()->count())->toBe(0);
    Event::assertNotDispatched(NotificationSignal::class);
});

it('keeps one row and one signal when the same event is handled twice (E05-REQ-16)', function () {
    $data = assignmentTickets();
    $hery = $data['users']['agent'];
    $arguments = [(string) Str::uuid(), $hery->id, NotificationType::TicketAssigned, ['ticket_id' => $data['tickets']['T']->id, 'by_user_id' => 1]];
    $job = new CreateUserNotification(...$arguments);

    runNotificationJob($job);
    runNotificationJob($job);
    runNotificationJob(new CreateUserNotification(...$arguments));

    expect(Notification::query()->count())->toBe(1);
    Event::assertDispatchedTimes(NotificationSignal::class, 1);
});

it('refuses in the database a second row for the same user and event (E05-REQ-16)', function () {
    $first = Notification::factory()->create();

    try {
        DB::transaction(fn () => Notification::factory()->create(['user_id' => $first->user_id, 'event_id' => $first->event_id]));
        $this->fail('The duplicate was accepted.');
    } catch (QueryException $exception) {
        expect($exception->getCode())->toBe('23505');
    }
});

it('keeps the assignment when the row cannot be written, and logs type and ids only (E05-REQ-16)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $ticket = $data['tickets']['F'];
    Notification::creating(function (): never {
        throw new RuntimeException('Titre secret dans le message');
    });
    $logged = captureLogs();
    $this->actingAs($sophie);

    putTicketAssignment($ticket, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $fanja->id])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $warnings = notificationWarnings($logged);

    expect($ticket->fresh()->assigned_user_id)->toBe($fanja->id)
        ->and(ticketAssignmentLines($ticket))->toHaveCount(2)
        ->and(ActivityLog::query()->where('action', 'ticket.assigned')->count())->toBe(1)
        ->and(Notification::query()->count())->toBe(0)
        ->and($warnings)->not->toBe([])
        ->and($warnings[0]->level)->toBe('warning')
        ->and($warnings[0]->context)->toBe([
            'type' => 'ticket.assigned',
            'event_id' => $warnings[0]->context['event_id'],
            'user_id' => $fanja->id,
            'ticket_id' => $ticket->id,
        ])
        ->and(json_encode(array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $logged->getArrayCopy())))->not->toContain('secret');
});

it('keeps the status change when the row cannot be written (E05-REQ-16)', function () {
    $data = assignmentTickets();
    $ticket = $data['tickets']['T'];
    Notification::creating(function (): never {
        throw new RuntimeException('down');
    });
    $this->actingAs($data['users']['agent']);

    $this->put(route('tickets.status.update', $ticket), ['status' => 'resolved'])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Statut mis à jour.');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved)
        ->and(ActivityLog::query()->where('action', 'ticket.status_changed')->count())->toBe(1);
});

it('keeps the action when the queue refuses the job (E05-REQ-16)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $conversation = $data['conversations']['F'];
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('redis://secret'));
    $logged = captureLogs();
    $this->actingAs($sophie);

    putAssignment($conversation, ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $fanja->id])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $warnings = notificationWarnings($logged);

    expect($conversation->fresh()->assigned_user_id)->toBe($fanja->id)
        ->and(assignmentLines($conversation))->toHaveCount(1)
        ->and($warnings)->toHaveCount(1)
        ->and(array_keys($warnings[0]->context))->toBe(['type', 'event_id', 'user_id', 'conversation_id'])
        ->and(json_encode($warnings[0]->context))->not->toContain('secret');
});

it('keeps the created ticket when it cannot be read back for its notification (E05-REQ-16)', function () {
    $data = ticketPerimeter();
    Ticket::retrieved(function (): never {
        throw new RuntimeException('Titre secret');
    });
    $logged = captureLogs();
    $this->actingAs($data['users']['agent']);

    $this->post(route('tickets.store'), [
        'title' => 'Ticket gardé',
        'team_id' => $data['teams']['Direction']->id,
        'assigned_user_id' => $data['users']['mamy']->id,
    ])->assertRedirect()->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $warnings = notificationWarnings($logged);

    expect(DB::table('tickets')->count())->toBe(1)
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['event' => 'ticket.created', 'ticket_id' => (int) DB::table('tickets')->value('id')])
        ->and(json_encode($warnings[0]->context))->not->toContain('secret');
});

it('still notifies the new assignee when the job of the former one fails (E05-REQ-16)', function () {
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja, 'agent' => $hery] = $data['users'];
    Notification::creating(function (Notification $notification) use ($hery): void {
        if ($notification->user_id === $hery->id) {
            throw new RuntimeException('down');
        }
    });
    $logged = captureLogs();
    $this->actingAs($sophie);

    putTicketAssignment($data['tickets']['T'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $fanja->id])->assertRedirect();

    expect(notificationTypes($fanja))->toBe(['ticket.assigned'])
        ->and(notificationTypes($hery))->toBe([])
        ->and(notificationWarnings($logged))->not->toBe([])
        ->and(array_unique(array_map(fn (MessageLogged $log): int => $log->context['user_id'], notificationWarnings($logged))))->toBe([$hery->id]);
});

it('never carries a title, a name or a message in data, job payload, broadcast or logs (INV-4)', function () {
    $data = ticketConversation();
    ['supervisor' => $sophie, 'agent' => $hery, 'mamy' => $mamy] = $data['users'];
    $support = $data['teams']['Support'];
    $support->members()->attach($mamy);
    $conversation = $data['conversations']['G'];
    $conversation->chat->forceFill(['title' => 'Groupe Zarasecret'])->save();
    $logged = captureLogs();
    // Vraie file : la charge enregistrée est lue avant le worker.
    config(['queue.default' => 'database']);
    $this->actingAs($sophie);

    putAssignment($conversation, ['team_id' => $support->id, 'assigned_user_id' => $hery->id])->assertSessionHasNoErrors();
    $this->post(route('tickets.store'), ['title' => 'Titre Zarasecret', 'team_id' => $support->id, 'assigned_user_id' => $mamy->id])->assertSessionHasNoErrors();

    $payloads = DB::table('jobs')->where('queue', 'default')->pluck('payload')->implode('');
    runQueueWorkerOnce('default');
    runQueueWorkerOnce('default');

    $secrets = ['Zarasecret', 'Sophie', 'Hery', 'Mamy', 'Mon compte pub'];
    $stored = json_encode(Notification::query()->pluck('data')->all(), JSON_UNESCAPED_UNICODE);
    $signals = json_encode(Event::dispatched(NotificationSignal::class)->map(fn (array $pair): array => $pair[0]->broadcastWith())->all());
    $journal = json_encode(array_map(fn (MessageLogged $log): array => [$log->message, $log->context], $logged->getArrayCopy()), JSON_UNESCAPED_UNICODE);

    expect(Notification::query()->count())->toBe(2)
        ->and($payloads)->toContain('CreateUserNotification');

    foreach ($secrets as $secret) {
        expect($payloads)->not->toContain($secret)
            ->and($stored)->not->toContain($secret)
            ->and($signals)->not->toContain($secret)
            ->and($journal)->not->toContain($secret);
    }
});

it('keeps the message of the original error out of the log and of failed_jobs (Q72)', function () {
    $data = assignmentTickets();
    Notification::creating(function (): never {
        throw new RuntimeException('Titre Zarasecret dans le message');
    });
    $logged = captureLogs();
    config(['queue.default' => 'database']);
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $data['users']['fanja']->id])->assertRedirect();
    runWorkerThreeTimes('default');

    $failed = (string) DB::table('failed_jobs')->value('exception');
    $journal = implode("\n", array_map(
        fn (MessageLogged $log): string => $log->message.' '.json_encode($log->context).' '.($log->context['exception'] ?? ''),
        $logged->getArrayCopy(),
    ));

    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and($failed)->toContain('NotificationCreationFailed: RuntimeException')
        ->and($failed)->not->toContain('Zarasecret')
        ->and($journal)->toContain('NotificationCreationFailed')
        ->and($journal)->toContain('Notification creation failed')
        ->and($journal)->not->toContain('Zarasecret');
});
