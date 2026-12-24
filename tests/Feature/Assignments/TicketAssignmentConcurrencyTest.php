<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Models\TicketAssignment;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Deux réaffectations simultanées d'un ticket (E05-REQ-11).
 */

it('waits for the other writer of a ticket, then records the value it replaces (E05-REQ-11)', function () {
    $tables = ['notifications', 'ticket_assignments', 'tickets', 'team_members', 'users', 'teams'];

    withCommittedFixtures($tables, function (Connection $other, Closure $commit): void {
        [$support, $logistique, $fanja, $lova, $lina, $id] = $commit(function (): array {
            $support = Team::query()->create(['name' => 'Support']);
            $logistique = Team::query()->create(['name' => 'Logistique']);
            $hery = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Hery R.']);
            $fanja = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Fanja']);
            $lova = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Lova']);
            $lina = User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Lina']);
            $support->members()->attach([$hery->id, $fanja->id, $lina->id]);
            $logistique->members()->attach([$lova->id, $lina->id]);
            $id = openTicket($lina, $support, $hery)->id;

            return [$support, $logistique, $fanja, $lova, $lina, $id];
        });

        $by = User::query()->findOrFail($lina->id);
        $target = Team::query()->findOrFail($logistique->id);
        $stale = Ticket::query()->findOrFail($id);
        $service = app(AssignmentService::class);

        $other->beginTransaction();
        $other->table('tickets')->where('id', $id)->lockForUpdate()->first();

        DB::statement("SET LOCAL lock_timeout = '200ms'");

        try {
            $service->reassignTicket($by, $stale, $target, $lova->id);
            $this->fail('The service did not wait for the row lock.');
        } catch (QueryException $exception) {
            expect($exception->getCode())->toBe('55P03');
        }

        $other->table('tickets')->where('id', $id)->update(['assigned_user_id' => $fanja->id]);
        $other->table('ticket_assignments')->where('ticket_id', $id)->update(['unassigned_at' => now()]);
        $other->table('ticket_assignments')->insert([
            'ticket_id' => $id,
            'team_id' => $support->id,
            'user_id' => $fanja->id,
            'assigned_by' => $lina->id,
            'assigned_at' => now(),
        ]);
        $other->commit();

        expect($service->reassignTicket($by, $stale, $target, $lova->id))->toBeTrue();

        expect(ActivityLog::query()->where('subject_type', 'ticket')->where('subject_id', $id)->sole()->details['from'])
            ->toEqual(['team_id' => $support->id, 'user_id' => $fanja->id])
            ->and(TicketAssignment::query()->where('ticket_id', $id)->whereNull('unassigned_at')->sole()->user_id)
            ->toBe($lova->id)
            ->and(TicketAssignment::query()->where('ticket_id', $id)->count())->toBe(3);
    });
});
