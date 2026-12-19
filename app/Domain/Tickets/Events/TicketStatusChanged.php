<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Statut d'un ticket changé (AD-4, Q57 §8). Identifiant et valeurs de statut
 * seulement, publiés après validation. Aucun écouteur au Lot 4 et aucune
 * diffusion temps réel avant le Lot 5 (Q53 §6).
 */
class TicketStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $ticketId,
        public readonly string $from,
        public readonly string $to,
    ) {}
}
