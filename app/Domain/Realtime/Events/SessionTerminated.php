<?php

namespace App\Domain\Realtime\Events;

use App\Domain\Realtime\Channels;
use App\Domain\Realtime\Enums\RealtimeEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Compte désactivé : le navigateur de l'utilisateur quitte ses canaux et
 * retourne à la connexion (Q49 §7, R30). Identifiant seul (INV-4).
 */
class SessionTerminated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly int $userId) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(Channels::user($this->userId))];
    }

    public function broadcastAs(): string
    {
        return RealtimeEvent::SessionTerminated->value;
    }

    /**
     * @return array{type: string, id: int}
     */
    public function broadcastWith(): array
    {
        return ['type' => RealtimeEvent::SessionTerminated->value, 'id' => $this->userId];
    }
}
