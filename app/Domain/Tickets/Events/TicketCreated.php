<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket créé (AD-4). Identifiant seulement, publié après validation. Aucun
 * écouteur au Lot 4 et aucune diffusion temps réel avant le Lot 5 (Q53 §6, Q55 §9).
 */
class TicketCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $ticketId) {}
}
