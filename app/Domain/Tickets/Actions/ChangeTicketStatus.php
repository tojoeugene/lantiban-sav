<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Events\TicketStatusChanged;
use App\Domain\Tickets\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Change le statut d'un ticket (F10, R15, Q52, Q57 §2-§3, §5). La ligne est
 * verrouillée et relue : une valeur déjà en place ne change rien (ni date, ni
 * historique, ni événement). « Résolu » renseigne une nouvelle date de
 * résolution et efface la date de fermeture ; « Fermé » renseigne la date de
 * fermeture et garde celle de résolution ; les autres statuts effacent les
 * deux. Ni l'équipe ni le responsable ne sont touchés (INV-7).
 */
class ChangeTicketStatus
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @return bool vrai quand le statut a changé
     */
    public function handle(User $by, Ticket $ticket, TicketStatus $to): bool
    {
        return DB::transaction(function () use ($by, $ticket, $to): bool {
            $row = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $row->status;

            if ($from === $to) {
                return false;
            }

            $now = CarbonImmutable::now();

            $row->status = $to;

            match ($to) {
                TicketStatus::Resolved => $row->forceFill(['resolved_at' => $now, 'closed_at' => null]),
                TicketStatus::Closed => $row->forceFill(['closed_at' => $now]),
                default => $row->forceFill(['resolved_at' => null, 'closed_at' => null]),
            };
            $row->save();

            $this->activity->record($by, ActivityAction::TicketStatusChanged, $row, [
                'from' => $from->value,
                'to' => $to->value,
            ]);

            TicketStatusChanged::dispatch($row->id, $from->value, $to->value, $by->id);

            return true;
        });
    }
}
