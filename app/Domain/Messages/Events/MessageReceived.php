<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Message entrant enregistré (AD-4). Publié après la validation de la
 * transaction, avec les seuls identifiants : aucun contenu (AD-5). Diffusé en
 * temps réel par `BroadcastRealtimeEvents` (Q49).
 */
class MessageReceived implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
