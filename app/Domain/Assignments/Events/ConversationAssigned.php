<?php

namespace App\Domain\Assignments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Conversation affectée ou réaffectée (AD-4). Identifiants seulement, publiés
 * après validation : anciennes et nouvelles valeurs pour les notifications et
 * le temps réel du Lot 5. Aucun écouteur pour l'instant.
 */
class ConversationAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $byUserId,
        public readonly ?int $fromTeamId,
        public readonly ?int $fromUserId,
        public readonly int $toTeamId,
        public readonly ?int $toUserId,
    ) {}
}
