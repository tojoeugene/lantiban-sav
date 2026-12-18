<?php

namespace App\Domain\Conversations\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Conversation rouverte par un agent (AD-4). Identifiant seulement ; sans listener avant le temps réel
 * (story 3.6).
 */
class ConversationReopened implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $conversationId) {}
}
