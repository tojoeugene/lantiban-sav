<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket modifié (AD-4, Q57 §8). Identifiant et noms des champs seulement,
 * publiés après validation. Aucun écouteur au Lot 4 et aucune diffusion
 * temps réel avant le Lot 5 (Q53 §6).
 */
class TicketUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<string>  $fields  colonnes modifiées
     */
    public function __construct(
        public readonly int $ticketId,
        public readonly array $fields,
    ) {}
}
