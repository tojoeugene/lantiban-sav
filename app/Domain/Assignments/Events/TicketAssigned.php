<?php

namespace App\Domain\Assignments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket réaffecté ou pris en charge (AD-4) ; la première affectation, à la
 * création, ne le publie pas (Q71 §7). Identifiants seulement, publiés après
 * validation : anciennes et nouvelles valeurs pour les notifications et le
 * temps réel du Lot 5. Aucun écouteur pour l'instant.
 */
class TicketAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $ticketId,
        public readonly int $byUserId,
        public readonly ?int $fromTeamId,
        public readonly ?int $fromUserId,
        public readonly int $toTeamId,
        public readonly ?int $toUserId,
    ) {}
}
