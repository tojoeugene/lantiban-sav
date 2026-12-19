<?php

namespace App\Domain\Realtime\Events;

use App\Domain\Realtime\Enums\RealtimeEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Signal « quelque chose a changé dans cette conversation » (Q49 §2). La
 * charge se limite à des identifiants : jamais de texte, de nom, de fichier ni
 * de token (INV-4, AD-5) ; le navigateur recharge par les contrôleurs.
 */
class ConversationUpdate implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<string>  $channels  Noms sans préfixe, construits par `Channels`.
     */
    public function __construct(
        public readonly RealtimeEvent $event,
        public readonly int $id,
        public readonly int $conversationId,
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
     * @return array{type: string, id: int, conversationId: int}
     */
    public function broadcastWith(): array
    {
        return [
            'type' => $this->event->value,
            'id' => $this->id,
            'conversationId' => $this->conversationId,
        ];
    }
}
