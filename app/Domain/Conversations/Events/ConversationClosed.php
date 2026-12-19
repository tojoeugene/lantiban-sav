<?php

namespace App\Domain\Conversations\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Conversation fermée par un agent (AD-4). Identifiant seulement ; diffusé en temps réel par
 * `BroadcastRealtimeEvents` (Q49).
 */
class ConversationClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $conversationId) {}
}
