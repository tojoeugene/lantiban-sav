<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket créé (AD-4). Identifiant seulement, publié après validation. Les
 * notifications l'écoutent (Q62) ; aucune diffusion temps réel avant la story
 * 5.4 (Q53 §6, Q55 §9).
 */
class TicketCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $ticketId) {}
}
