<?php

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Tickets\Events\TicketCreated;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;

beforeEach(fn () => resetTicketNumbers());

it('writes ticket.created then ticket.assigned and dispatches TicketCreated once (E04-REQ-25, E04-REQ-26)', function () {
    $data = ticketPerimeter();
    $supervisor = $data['users']['supervisor'];
    $this->actingAs($supervisor);
    Event::fake([TicketCreated::class]);

    $this->post(route('tickets.store'), [
        'title' => 'Secret title',
        'description' => 'Secret description',
        'team_id' => $data['teams']['Support']->id,
        'assigned_user_id' => $data['users']['agent']->id,
    ])->assertRedirect();

    $ticket = Ticket::query()->sole();
    $rows = ActivityLog::query()->orderBy('id')->get();

    expect($rows->pluck('action')->all())->toBe(['ticket.created', 'ticket.assigned'])
        ->and($rows->pluck('subject_type')->unique()->all())->toBe(['ticket'])
        ->and($rows->pluck('subject_id')->unique()->all())->toBe([$ticket->id])
        ->and($rows->pluck('user_id')->unique()->all())->toBe([$supervisor->id])
        ->and($rows[0]->details)->toBeNull()
        ->and($rows[1]->details)->toBe(['team_id' => $data['teams']['Support']->id, 'user_id' => $data['users']['agent']->id])
        ->and(json_encode($rows->all(), JSON_THROW_ON_ERROR))->not->toContain('Secret');

    Event::assertDispatchedTimes(TicketCreated::class, 1);
    Event::assertDispatched(TicketCreated::class, fn (TicketCreated $event): bool => $event->ticketId === $ticket->id);
});

it('writes a null user in ticket.assigned for a ticket without assignee', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);

    $this->post(route('tickets.store'), ['title' => 'Sans', 'team_id' => $data['teams']['Support']->id])->assertRedirect();

    expect(ActivityLog::query()->where('action', 'ticket.assigned')->sole()->details)
        ->toBe(['team_id' => $data['teams']['Support']->id, 'user_id' => null]);
});

it('rolls the ticket, its assignment, its history and its event back when the history fails (E04-REQ-26)', function () {
    $data = ticketPerimeter();
    $this->actingAs($data['users']['supervisor']);
    Event::fake([TicketCreated::class]);

    $this->partialMock(ActivityLogger::class, function (MockInterface $mock): void {
        $mock->shouldReceive('record')
            ->with(Mockery::any(), ActivityAction::TicketAssigned, Mockery::any(), Mockery::any())
            ->andThrow(new RuntimeException('history down'));
        $mock->shouldReceive('record')->passthru();
    });

    $this->post(route('tickets.store'), ['title' => 'Annulé', 'team_id' => $data['teams']['Support']->id])->assertStatus(500);

    expect(Ticket::query()->count())->toBe(0)
        ->and(TicketAssignment::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
    Event::assertNotDispatched(TicketCreated::class);
});
