<?php

namespace App\Http\Requests\Tickets\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Models\Ticket;

/**
 * Résout le ticket de la route dans le périmètre de l'utilisateur (404 hors
 * périmètre), avant la politique et la validation (INV-1).
 */
trait ResolvesVisibleTicket
{
    private ?Ticket $resolved = null;

    public function ticket(): Ticket
    {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $this->resolved ??= Ticket::query()
            ->visibleTo($user)
            ->findOrFail((string) $this->route('ticket'));
    }
}
