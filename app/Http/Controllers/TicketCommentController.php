<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Actions\AddTicketComment;
use App\Http\Requests\Tickets\StoreTicketCommentRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Commentaires internes d'un ticket (F09, R32, Q58). Les routes exigent
 * `tickets.view` puis `tickets.comment` (403) ; le ticket se lit dans le
 * périmètre (404) et la politique `comment` est contrôlée (INV-1). Rien ici ne
 * parle à Telegram ni à la file (INV-2).
 */
class TicketCommentController extends Controller
{
    public function store(StoreTicketCommentRequest $request, AddTicketComment $comment): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $ticket = $request->ticket();
        $comment->handle($user, $ticket, $request->body(), $request->mentions());

        return back(fallback: route('tickets.show', $ticket));
    }
}
