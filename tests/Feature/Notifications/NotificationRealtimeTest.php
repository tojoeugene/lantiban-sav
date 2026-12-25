<?php

use App\Domain\Notifications\Models\Notification;
use App\Domain\Realtime\Events\NotificationSignal;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * Signal `notification.created` (E05-REQ-19, AD-5) : le canal du seul
 * destinataire, l'identifiant seul, et jamais un échec si Reverb est arrêté.
 */

beforeEach(fn () => resetTicketNumbers());

it('signals the new row on the personal channel of its recipient only (E05-REQ-19)', function () {
    Event::fake([NotificationSignal::class]);
    $data = assignmentTickets();
    ['supervisor' => $sophie, 'fanja' => $fanja] = $data['users'];
    $this->actingAs($sophie);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $fanja->id]);

    $row = Notification::query()->sole();

    Event::assertDispatchedTimes(NotificationSignal::class, 1);
    Event::assertDispatched(NotificationSignal::class, function (NotificationSignal $signal) use ($fanja, $row): bool {
        expect(array_map(fn ($channel): string => $channel->name, $signal->broadcastOn()))->toBe(["private-user.{$fanja->id}"])
            ->and($signal->broadcastAs())->toBe('notification.created')
            ->and($signal->broadcastWith())->toBe(['type' => 'notification.created', 'id' => $row->id]);

        return true;
    });
});

it('keeps the row and does not retry when Reverb is down, logging ids only (E05-REQ-19)', function () {
    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request): never
        {
            throw new BroadcastException('unused');
        }

        public function validAuthenticationResponse($request, $result): never
        {
            throw new BroadcastException('unused');
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('http://reverb/apps/x?auth_signature=SIG');
        }
    });
    config(['broadcasting.default' => 'failing', 'broadcasting.connections.failing' => ['driver' => 'failing']]);
    $data = assignmentTickets();
    $fanja = $data['users']['fanja'];
    $logged = captureLogs();
    config(['queue.default' => 'database']);
    $this->actingAs($data['users']['supervisor']);

    putTicketAssignment($data['tickets']['F'], ['team_id' => $data['teams']['Support']->id, 'assigned_user_id' => $fanja->id])->assertRedirect();
    runQueueWorkerOnce('default');

    $row = Notification::query()->sole();
    $warnings = array_values(array_filter($logged->getArrayCopy(), fn (MessageLogged $log): bool => $log->message === 'Realtime broadcast failed'
        && $log->context['event'] === 'notification.created'));

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['event' => 'notification.created', 'id' => $row->id, 'user_id' => $fanja->id])
        ->and(json_encode($warnings[0]->context))->not->toContain('SIG');
});
