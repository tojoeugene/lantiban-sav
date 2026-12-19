<?php

namespace App\Http\Controllers;

use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\ListTickets;
use App\Http\Presenters\Tickets\TicketPresenter;
use App\Http\Requests\Tickets\StoreTicketRequest;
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
    public function __construct(private readonly TicketPresenter $presenter) {}

    public function index(Request $request, ListTickets $list, SearchCustomers $search): Response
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
            'teamOptions' => fn (): array => $canCreate ? $this->teamOptions($user) : [],
            // Fiches proposées par le champ Client (Q55 §2) : lues à la demande.
            'customerOptions' => Inertia::optional(fn (): array => $canCreate
                ? $search->handle($request->query('recherche_client'))
                : []),
        ]);
    }

    public function show(Request $request, string $ticket): Response
    {
        $user = $this->user($request);

        $found = Ticket::query()
            ->visibleTo($user, Perimeter::for($user))
            ->with(['team:id,name', 'assignee:id,name', 'customer:id,name', 'requester:id,name'])
            ->findOrFail($ticket);

        return Inertia::render('tickets/Show', [
            'ticket' => $this->presenter->detail($found),
        ]);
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

    /**
     * @return list<array{id: int, name: string, mine: bool, members: list<array{id: int, name: string}>}>
     */
    private function teamOptions(User $user): array
    {
        $teams = Team::query()
            ->with(['activeMembers' => fn ($members) => $members->orderBy('users.name')->orderBy('users.id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return $this->presenter->teamOptions($teams, Perimeter::for($user)->teamIds());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user;
    }
}
