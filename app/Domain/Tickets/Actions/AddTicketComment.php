<?php

namespace App\Domain\Tickets\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Events\TicketCommentAdded;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketComment;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute un commentaire interne à un ticket (F09, R32, Q58) : la ligne et son
 * entrée d'historique dans une seule transaction. Le ticket n'est pas écrit
 * (statut, dates, équipe, responsable, `updated_at`) et rien ne part vers
 * Telegram ni la file (INV-2).
 */
class AddTicketComment
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $author, Ticket $ticket, string $body): TicketComment
    {
        return DB::transaction(function () use ($author, $ticket, $body): TicketComment {
            $comment = TicketComment::query()->forceCreate([
                'ticket_id' => $ticket->id,
                'user_id' => $author->id,
                'body' => $body,
            ]);

            // Le texte du commentaire n'entre jamais dans l'historique (AD-12).
            $this->activity->record($author, ActivityAction::TicketCommentAdded, $ticket, ['comment_id' => $comment->id]);

            TicketCommentAdded::dispatch($ticket->id, $comment->id);

            return $comment;
        });
    }
}
