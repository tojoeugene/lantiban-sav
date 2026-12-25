<?php

namespace App\Domain\Realtime\Events;

use App\Domain\Realtime\Enums\RealtimeEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Signal « quelque chose a changé dans ce ticket » (Q63 §2). La charge se
 * limite à des identifiants : jamais de titre, de texte ni de nom (INV-4) ; le
 * navigateur recharge par les contrôleurs.
 */
class TicketUpdate implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<string>  $channels  Noms sans préfixe, construits par `Channels`.
     */
    public function __construct(
        public readonly RealtimeEvent $event,
        public readonly int $id,
        public readonly int $ticketId,
        public readonly array $channels,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name): PrivateChannel => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return $this->event->value;
    }

    /**
     * @return array{type: string, id: int, ticketId: int}
     */
    public function broadcastWith(): array
    {
        return [
            'type' => $this->event->value,
            'id' => $this->id,
            'ticketId' => $this->ticketId,
        ];
    }
}
