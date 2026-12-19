<?php

namespace App\Domain\Conversations\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Priorité d'une conversation modifiée (AD-4). Identifiant seulement ; diffusé en temps réel par
 * `BroadcastRealtimeEvents` (Q49).
 */
class ConversationPriorityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $conversationId) {}
}
