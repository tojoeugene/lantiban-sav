<?php

namespace App\Domain\Tickets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Commentaire ajouté à un ticket (AD-4, Q58 §6). Identifiants seulement, jamais
 * le texte, publiés après validation. Diffusé par le temps réel (Q63).
 */
class TicketCommentAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $ticketId,
        public readonly int $commentId,
    ) {}
}
