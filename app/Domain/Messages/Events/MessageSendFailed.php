<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Réponse passée en échec d'envoi (AD-4). Identifiants seulement : aucun
 * contenu (AD-5). Diffusé en temps réel par `BroadcastRealtimeEvents` (Q49).
 */
class MessageSendFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
