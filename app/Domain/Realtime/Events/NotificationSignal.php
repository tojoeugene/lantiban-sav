<?php

namespace App\Domain\Realtime\Events;

use App\Domain\Realtime\Channels;
use App\Domain\Realtime\Enums\RealtimeEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * « Une notification vient d'arriver » (E05-REQ-19, AD-5) : sur le canal
 * personnel du seul destinataire, avec son identifiant et rien d'autre (INV-4).
 */
class NotificationSignal implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $notificationId,
        public readonly int $userId,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(Channels::user($this->userId))];
    }

    public function broadcastAs(): string
    {
        return RealtimeEvent::NotificationCreated->value;
    }

    /**
     * @return array{type: string, id: int}
     */
    public function broadcastWith(): array
    {
        return ['type' => RealtimeEvent::NotificationCreated->value, 'id' => $this->notificationId];
    }
}
