<?php

namespace App\Domain\Conversations\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Priorité d'une conversation modifiée (AD-4). Identifiant seulement ; sans listener avant le temps réel
 * (story 3.6).
 */
class ConversationPriorityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $conversationId) {}
}
