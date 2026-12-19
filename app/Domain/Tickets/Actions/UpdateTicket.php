<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Events\TicketUpdated;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Modifie les champs d'un ticket : titre, description, priorité, échéance,
 * client (F09, Q52, Q57 §1, §5). Le formulaire entier est reçu ; la ligne est
 * verrouillée et relue, et seuls les champs réellement changés sont écrits.
 * Sans changement, rien n'est écrit (ni date de modification, ni historique,
 * ni événement). L'historique ne porte jamais le texte du titre ni de la
 * description. Ni le statut, ni l'équipe, ni le responsable ne sont touchés
 * (INV-7).
 */
class UpdateTicket
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array{title: string, description: string|null, priority: TicketPriority, due_at: string|null, customer_id: int|null}  $fields
     * @return list<string> colonnes modifiées, dans l'ordre de Q57 §5
     */
    public function handle(User $by, Ticket $ticket, array $fields): array
    {
        return DB::transaction(function () use ($by, $ticket, $fields): array {
            $row = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            $current = [
                'title' => $row->title,
                'description' => $row->description,
                'priority' => $row->priority,
                'due_at' => $row->due_at?->toDateString(),
                'customer_id' => $row->customer_id,
            ];

            $changed = [];
            foreach (['title', 'description', 'priority', 'due_at', 'customer_id'] as $column) {
                if ($current[$column] !== $fields[$column]) {
                    $changed[] = $column;
                }
            }

            if ($changed === []) {
                return [];
            }

            $row->forceFill(array_intersect_key($fields, array_flip($changed)))->save();

            $details = ['fields' => $changed];
            if (in_array('priority', $changed, true)) {
                $details['priority'] = ['from' => $current['priority']->value, 'to' => $fields['priority']->value];
            }
            foreach (['due_at', 'customer_id'] as $column) {
                if (in_array($column, $changed, true)) {
                    $details[$column] = ['from' => $current[$column], 'to' => $fields[$column]];
                }
            }

            $this->activity->record($by, ActivityAction::TicketUpdated, $row, $details);

            TicketUpdated::dispatch($row->id, $changed);

            return $changed;
        });
    }
}
