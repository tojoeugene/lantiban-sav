<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Messages ajoutés à un ticket existant (AD-4, Q56 §9). Identifiants
 * seulement, publiés après validation. Diffusé par le temps réel (Q63).
 */
class TicketMessagesAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<int>  $messageIds  identifiants réellement ajoutés
     */
    public function __construct(
        public readonly int $ticketId,
        public readonly array $messageIds,
    ) {}
}
