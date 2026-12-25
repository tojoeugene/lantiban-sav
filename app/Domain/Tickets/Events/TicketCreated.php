<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket créé (AD-4). Identifiant seulement, publié après validation. Les
 * notifications (Q62) et le temps réel (Q63) l'écoutent.
 */
class TicketCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $ticketId) {}
}
