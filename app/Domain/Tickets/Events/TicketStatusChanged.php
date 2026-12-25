<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Statut d'un ticket changé (AD-4, Q57 §8). Identifiants (ticket et auteur) et
 * valeurs de statut seulement, publiés après validation. Les notifications
 * (Q62) et le temps réel (Q63) l'écoutent.
 */
class TicketStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $ticketId,
        public readonly string $from,
        public readonly string $to,
        public readonly int $byUserId,
    ) {}
}
