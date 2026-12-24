<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Events\TicketAssigned;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Models\Ticket;
use Database\Factories\TicketFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => resetTicketNumbers());

it('records the first assignment with and without an assignee (E04-REQ-19)', function () {
    $data = ticketPerimeter();
    $supervisor = $data['users']['supervisor'];
    $this->actingAs($supervisor);
    $support = $data['teams']['Support'];

    $this->post(route('tickets.store'), ['title' => 'Avec', 'team_id' => $support->id, 'assigned_user_id' => $data['users']['agent']->id]);
    $this->post(route('tickets.store'), ['title' => 'Sans', 'team_id' => $support->id]);

    [$with, $without] = Ticket::query()->orderBy('id')->get()->all();
    [$lineWith, $lineWithout] = TicketAssignment::query()->orderBy('id')->get()->all();

    expect($with->team_id)->toBe($support->id)
        ->and($with->assigned_user_id)->toBe($data['users']['agent']->id)
        ->and($without->team_id)->toBe($support->id)
        ->and($without->assigned_user_id)->toBeNull()
        ->and($lineWith->ticket_id)->toBe($with->id)
        ->and($lineWith->team_id)->toBe($support->id)
        ->and($lineWith->user_id)->toBe($data['users']['agent']->id)
        ->and($lineWith->assigned_by)->toBe($supervisor->id)
        ->and($lineWith->assigned_at)->not->toBeNull()
        ->and($lineWith->unassigned_at)->toBeNull()
        ->and($lineWithout->ticket_id)->toBe($without->id)
        ->and($lineWithout->user_id)->toBeNull()
        ->and($lineWithout->assigned_by)->toBe($supervisor->id);
});

it('refuses an assignee outside the team, inactive or unknown and writes nothing (E04-REQ-18)', function (string $who) {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);
    $assigneeId = $who === 'unknown' ? 999999 : $data['users'][$who]->id;

    $this->post(route('tickets.store'), [
        'title' => 'Refusé',
        'team_id' => $data['teams']['Direction']->id,
        'assigned_user_id' => $assigneeId,
    ])->assertSessionHasErrors(['assigned_user_id' => "Cet agent n'appartient pas à l'équipe choisie."]);

    expect(Ticket::query()->count())->toBe(0)
        ->and(TicketAssignment::query()->count())->toBe(0);

    $this->post(route('tickets.store'), ['title' => 'OK', 'team_id' => $data['teams']['Support']->id])->assertRedirect();
    expect(Ticket::query()->sole()->ticket_number)->toBe('SAV-000001');
})->with([
    'member of another team' => 'agent',
    'inactive member' => 'inactive',
    'unknown user' => 'unknown',
]);

it('refuses to reassign an assigned ticket (Lot 5)', function () {
    $data = ticketPerimeter();
    $ticket = TicketFactory::new()->createdBy($data['users']['supervisor'])->create();
    $service = app(AssignmentService::class);
    $support = $data['teams']['Support'];

    DB::transaction(function () use ($service, $data, $ticket, $support) {
        $service->assignTicket($data['users']['supervisor'], $ticket, $support, null);

        expect(fn () => $service->assignTicket($data['users']['supervisor'], $ticket, $support, null))
            ->toThrow(LogicException::class);
    });
});

it('rolls the whole creation back when the assignment fails', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);
    $before = TicketAssignment::query()->count();

    // Le responsable est refusé par le service même si la requête l'a laissé passer.
    $service = app(AssignmentService::class);
    $ticket = null;

    try {
        DB::transaction(function () use ($service, $data, &$ticket) {
            $ticket = TicketFactory::new()->createdBy($data['users']['supervisor'])->create();
            $service->assignTicket($data['users']['supervisor'], $ticket, $data['teams']['Direction'], $data['users']['agent']);
        });
    } catch (ValidationException) {
    }

    expect(Ticket::query()->count())->toBe(0)
        ->and(TicketAssignment::query()->count())->toBe($before);
});

it('writes one line and two history rows at creation, without TicketAssigned (Q55, Q71 §7)', function () {
    Event::fake([TicketAssigned::class, TicketCreated::class]);
    $data = ticketPerimeter();

    $ticket = app(CreateTicket::class)->handle(
        $data['users']['supervisor'],
        ['title' => 'Compte pub', 'description' => null, 'status' => TicketStatus::New, 'priority' => TicketPriority::Normal, 'due_at' => null],
        $data['teams']['Support'],
        $data['users']['agent'],
        null,
    );

    expect(TicketAssignment::query()->where('ticket_id', $ticket->id)->count())->toBe(1)
        ->and(ActivityLog::query()->where('subject_type', 'ticket')->where('subject_id', $ticket->id)->orderBy('id')->pluck('action')->all())
        ->toBe(['ticket.created', 'ticket.assigned']);

    Event::assertDispatchedTimes(TicketCreated::class, 1);
    Event::assertNotDispatched(TicketAssigned::class);
});
