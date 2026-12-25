<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\Queries\AssignableTeams;
use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Mentions\Queries\MentionableColleagues;
use App\Domain\Tags\Queries\ElementTags;
use App\Domain\Tickets\Actions\ChangeTicketStatus;
use App\Domain\Tickets\Actions\CreateTicket;
use App\Domain\Tickets\Actions\UpdateTicket;
use App\Domain\Tickets\Enums\TicketListView;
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
use App\Http\Requests\Tickets\TicketListRequest;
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

    public function index(TicketListRequest $request, ListTickets $list, SearchCustomers $search, TicketTeamOptions $teamOptions): Response
    {
        $user = $this->user($request);
        $perimeter = Perimeter::for($user);
        // Le compteur de navigation relit ce périmètre au lieu d'en construire un autre.
        $request->attributes->set(ConversationController::PERIMETER_ATTRIBUTE, $perimeter);

        // Vue, filtres normalisés, menus et page : lus une fois, à la première prop demandée.
        $loaded = null;
        $load = function () use (&$loaded, $request, $list, $user, $perimeter): array {
            if ($loaded !== null) {
                return $loaded;
            }

            [$filters, $options] = $list->resolve($user, $perimeter, $request->filters($perimeter->globalFor(Permission::TicketsViewAll)));
            $page = $list->handle($user, $perimeter, $filters);

            return $loaded = ['filters' => $filters, 'options' => $options, 'page' => $page];
        };

        $canCreate = $user->hasPermission(Permission::TicketsCreate);

        return Inertia::render('tickets/Index', [
            // La liste ne se lit que si elle est demandée : un rechargement partiel
            // d'une autre prop (recherche de client du dialogue) ne l'interroge pas.
            'tickets' => function () use ($request, $load, $list, $user, $perimeter): array {
                ['filters' => $filters, 'page' => $page] = $load();

                // Une page au-delà de la dernière (lien ancien, dernière ligne partie
                // en direct) ne doit pas faire croire à une liste vide.
                if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
                    $query = $filters->toQuery() + ($page->lastPage() > 1 ? ['page' => $page->lastPage()] : []);

                    throw new HttpResponseException(redirect()->to($request->url().($query === [] ? '' : '?'.http_build_query($query))));
                }

                $ids = array_values(array_map(fn (Ticket $ticket): int => $ticket->id, $page->items()));

                return $this->presenter->listPage($page, $list->overdueIds($user, $perimeter, $ids));
            },
            'filters' => fn (): array => $this->presenter->filters($load()['filters']),
            'filterOptions' => function () use ($load, $perimeter): array {
                $loaded = $load();
                $global = $perimeter->globalFor(Permission::TicketsViewAll);

                // « Tous » avec l'accès global (Q59), sinon « Tout mon périmètre » (Q68).
                $hidden = $global ? TicketListView::Perimeter : TicketListView::All;

                return [
                    // Dans l'ordre de l'énumération ; `array_values` : le tableau reste une liste.
                    'views' => array_values(array_map(
                        fn (TicketListView $view): string => $view->value,
                        array_filter(TicketListView::cases(), fn (TicketListView $view): bool => $view !== $hidden),
                    )),
                    ...$loaded['options'],
                ];
            },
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
        AssignableTeams $assignable,
        MentionableColleagues $mentionable,
        ElementTags $elementTags,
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
            'assign' => $user->can('assign', $found),
            // « M'affecter » seulement sur un ticket sans responsable.
            'selfAssign' => $found->assigned_user_id === null && $user->can('selfAssign', $found),
        ];

        return Inertia::render('tickets/Show', [
            'ticket' => $this->presenter->detail($found, $conversationId, $overdue),
            'linkedMessages' => fn (): array => array_values($linked->handle($user, $perimeter, $found)
                ->map(fn ($message): array => $this->messages->linked($message))
                ->all()),
            'comments' => fn (): array => $this->comments->present($commentsQuery->handle($found)),
            'history' => fn (): array => $this->history->present($historyQuery->handle($found)),
            // À part de `ticket` : les droits d'en ajouter ou d'en retirer viennent de `auth.permissions` (Q66).
            'tags' => fn (): array => $elementTags->handle($found),
            'can' => $can,
            // Équipes et membres du dialogue « Affecter » : lus seulement pour qui peut affecter.
            'assignmentTeams' => fn (): array => $can['assign']
                ? $this->presenter->teamOptions($assignable->handle($user), $perimeter->teamIds())
                : [],
            // Collègues proposés après « @ » dans un commentaire (Q64, Q74) : lus à la demande.
            'mentionables' => Inertia::optional(fn (): array => $can['comment']
                ? $mentionable->list($user, $found)
                : []),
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
            tagIds: $request->tagIds(),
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
