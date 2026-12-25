<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Tickets\Actions\AddMessagesToTicket;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Http\Requests\Tickets\AttachTicketMessagesRequest;
use App\Http\Requests\Tickets\StoreConversationTicketRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Tickets créés depuis une conversation ou complétés par ses messages (F09,
 * R31, Q51, Q56). Les routes exigent `conversations.view` puis
 * `tickets.create` ou `tickets.attach_messages` (403 avant toute lecture) ;
 * la conversation (404) et le ticket (404) se résolvent dans le périmètre de
 * l'utilisateur, la politique de la conversation est contrôlée (INV-1). Rien
 * ici ne parle à Telegram ni à la file (INV-2).
 */
class ConversationTicketController extends Controller
{
    public function store(StoreConversationTicketRequest $request, CreateTicket $create): RedirectResponse
    {
        $conversation = $request->conversation();

        $ticket = $create->handle(
            $this->user($request),
            $request->fields(),
            $request->team(),
            $request->assignee(),
            $request->customer(),
            $conversation,
            $request->messageIds(),
            $request->tagIds(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ticket {$ticket->ticket_number} créé."]);

        return back(fallback: route('conversations.show', $conversation));
    }

    public function attachMessages(AttachTicketMessagesRequest $request, AddMessagesToTicket $add): RedirectResponse
    {
        $conversation = $request->conversation();
        $ticket = $request->ticket();

        $added = $add->handle($this->user($request), $conversation, $ticket, $request->messageIds());

        $message = count($added) === 1
            ? "1 message ajouté à {$ticket->ticket_number}."
            : count($added)." messages ajoutés à {$ticket->ticket_number}.";

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(fallback: route('conversations.show', $conversation));
    }

    private function user(StoreConversationTicketRequest|AttachTicketMessagesRequest $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
