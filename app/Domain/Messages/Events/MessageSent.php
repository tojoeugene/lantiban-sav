<?php

namespace App\Domain\Messages\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Réponse confirmée par Telegram (AD-4). Identifiants seulement : aucun
 * contenu (AD-5). Sans listener avant le temps réel (story 3.6).
 */
class MessageSent implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
    ) {}
}
