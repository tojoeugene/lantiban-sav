<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Collection;

/**
 * Historique d'un ticket (F18, Q57 §7) : les 200 dernières lignes dont ce
 * ticket est le sujet, de la plus récente à la plus ancienne (ordre
 * d'enregistrement). L'appelant a déjà résolu un ticket visible (INV-1).
 */
class TicketHistory
{
    public const LIMIT = 200;

    /**
     * @return Collection<int, ActivityLog>
     */
    public function handle(Ticket $ticket): Collection
    {
        return ActivityLog::query()
            ->where('subject_type', $ticket->getMorphClass())
            ->where('subject_id', $ticket->id)
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
