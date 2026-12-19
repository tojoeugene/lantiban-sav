<?php

namespace App\Http\Controllers;

use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Actions\ChangeTicketStatus;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Domain\Tickets\Actions\UpdateTicket;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\LinkedMessages;
use App\Domain\Tickets\Queries\ListTickets;
use App\Domain\Tickets\Queries\TicketComments;
use App\Domain\Tickets\Queries\TicketHistory;
use App\Domain\Tickets\Queries\TicketTeamOptions;
use App\Http\Presenters\Conversations\MessagePresenter;
use App\Http\Presenters\Tickets\TicketCommentPresenter;
use App\Http\Presenters\Tickets\TicketHistoryPresenter;
use App\Http\Presenters\Tickets\TicketPresenter;
use App\Http\Requests\Tickets\StoreTicketRequest;
use App\Http\Requests\Tickets\TicketStatusRequest;
use App\Http\Requests\Tickets\UpdateTicketRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tickets (F09, F10, Q51, Q55). Les pages exigent `tickets.view`, la création
 * `tickets.create`, par la route (403 avant toute validation, INV-1). Toute
 * lecture passe par `Ticket::visibleTo` : hors périmètre ou inconnu, c'est 404.
 */
class TicketController extends Controller
{
    public function __construct(
        private readonly TicketPresenter $presenter,
        private readonly MessagePresenter $messages,
        private readonly TicketHistoryPresenter $history,
        private readonly TicketCommentPresenter $comments,
    ) {}

    public function index(Request $request, ListTickets $list, SearchCustomers $search, TicketTeamOptions $teamOptions): Response
    {
        $user = $this->user($request);
        $perimeter = Perimeter::for($user);
        $page = null;

        // La liste se lit aux visites complètes seulement : un rechargement partiel
        // (recherche de client du dialogue) ne l'interroge pas.
        if ($request->header('X-Inertia-Partial-Data') === null) {
            $page = $list->handle($user, $perimeter);

            // Une page au-delà de la dernière ne doit pas faire croire à une liste vide.
            if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
                throw new HttpResponseException(redirect()->to($request->url().($page->lastPage() > 1 ? '?page='.$page->lastPage() : '')));
            }
        }

        $canCreate = $user->hasPermission(Permission::TicketsCreate);

        return Inertia::render('tickets/Index', [
            'tickets' => fn (): array => $this->presenter->page($page ??= $list->handle($user, $perimeter)),
            'can' => ['create' => $canCreate],
            // Équipes et membres du dialogue « Nouveau ticket » : lus seulement pour qui peut créer.
            'teamOptions' => fn (): array => $canCreate ? $this->presenter->teamOptions($teamOptions->handle(), $perimeter->teamIds()) : [],
            // Fiches proposées par le champ Client (Q55 §2) : lues à la demande.
            'customerOptions' => Inertia::optional(fn (): array => $canCreate
                ? $search->handle($request->query('recherche_client'))
                : []),
        ]);
    }

    public function show(
        Request $request,
        LinkedMessages $linked,
        TicketHistory $historyQuery,
        TicketComments $commentsQuery,
        SearchCustomers $search,
        string $ticket,
    ): Response {
        $user = $this->user($request);
        $perimeter = Perimeter::for($user);

        $found = Ticket::query()
            ->visibleTo($user, $perimeter)
            ->with(['team:id,name', 'assignee:id,name', 'customer:id,name', 'requester:id,name', 'conversation'])
            ->findOrFail($ticket);

        // « Voir dans la conversation » seulement à qui voit la conversation (Q56 §8).
        $conversationId = $found->conversation !== null && $user->can('view', $found->conversation)
            ? $found->conversation->id
            : null;

        // « En retard » : une seule requête, par la portée `overdue` (AD-15, Q57 §4).
        $overdue = Ticket::query()
            ->visibleTo($user, $perimeter)
            ->whereKey($found->id)
            ->overdue()
            ->exists();

        $can = [
            'update' => $user->can('update', $found),
            'changeStatus' => $user->can('changeStatus', $found),
            'comment' => $user->can('comment', $found),
        ];

        return Inertia::render('tickets/Show', [
            'ticket' => $this->presenter->detail($found, $conversationId, $overdue),
            'linkedMessages' => fn (): array => array_values($linked->handle($user, $perimeter, $found)
                ->map(fn ($message): array => $this->messages->present($message))
                ->all()),
            'comments' => fn (): array => $this->comments->present($commentsQuery->handle($found)),
            'history' => fn (): array => $this->history->present($historyQuery->handle($found)),
            'can' => $can,
            // Fiches proposées par le champ Client du dialogue « Modifier » (Q57 §1) : lues à la demande.
            'customerOptions' => Inertia::optional(fn (): array => $can['update']
                ? $search->handle($request->query('recherche_client'))
                : []),
        ]);
    }

    public function update(UpdateTicketRequest $request, UpdateTicket $update): RedirectResponse
    {
        $ticket = $request->ticket();
        $changed = $update->handle($this->user($request), $ticket, $request->fields());

        // Sans changement, rien n'est écrit et aucun message n'est affiché (Q57 §1).
        if ($changed !== []) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Ticket enregistré.']);
        }

        return back(fallback: route('tickets.show', $ticket));
    }

    public function updateStatus(TicketStatusRequest $request, ChangeTicketStatus $changeStatus): RedirectResponse
    {
        $ticket = $request->ticket();

        if ($changeStatus->handle($this->user($request), $ticket, $request->status())) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Statut mis à jour.']);
        }

        return back(fallback: route('tickets.show', $ticket));
    }

    public function store(StoreTicketRequest $request, CreateTicket $create): RedirectResponse
    {
        $ticket = $create->handle(
            $this->user($request),
            $request->fields(),
            $request->team(),
            $request->assignee(),
            $request->customer(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ticket {$ticket->ticket_number} créé."]);

        return to_route('tickets.show', $ticket);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user;
    }
}
