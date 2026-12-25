<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Conversations\Queries\ListConversations;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\ListTickets;
use App\Domain\Tickets\Queries\TicketListFilters;
use App\Http\Presenters\Conversations\ConversationPresenter;
use App\Http\Presenters\Tickets\TicketPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tableau de bord (F17, Q68, Q78) : quatre chiffres et les listes de travail.
 * Chaque chiffre et chaque liste vient des requêtes des listes (AD-14) : un
 * objet de filtres donne le compte et l'adresse de la liste qui le montre. Ce
 * qui s'affiche dépend des permissions, jamais d'un nom de rôle (INV-1).
 */
class DashboardController extends Controller
{
    private const ROWS = 10;

    public function __construct(
        private readonly ListTickets $tickets,
        private readonly ListConversations $conversations,
        private readonly TicketPresenter $ticketPresenter,
        private readonly ConversationPresenter $conversationPresenter,
        private readonly AssignmentRights $rights,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $perimeter = Perimeter::for($user);
        // Les compteurs de navigation relisent ce périmètre au lieu d'en construire un autre.
        $request->attributes->set(ConversationController::PERIMETER_ATTRIBUTE, $perimeter);

        return Inertia::render('Dashboard', [
            'now' => Date::now('UTC')->toIso8601ZuluString(),
            'tiles' => fn (): array => $this->tiles($user, $perimeter),
            'lists' => fn (): ?array => $this->lists($user, $perimeter),
        ]);
    }

    /**
     * Sans accès aux conversations, les chiffres portent sur les seuls tickets (Q21).
     *
     * @return list<array{key: string, count: int, url: string}>
     */
    private function tiles(User $user, Perimeter $perimeter): array
    {
        $open = TicketStatus::open();

        if (! $user->hasPermission(Permission::ConversationsView)) {
            return [
                $this->ticketTile($user, $perimeter, 'myOpenTickets', new TicketListFilters(statuses: $open)),
                $this->ticketTile($user, $perimeter, 'myOverdueTickets', new TicketListFilters(statuses: $open, overdue: true)),
                $this->ticketTile($user, $perimeter, 'myUrgentTickets', new TicketListFilters(statuses: $open, priorities: [TicketPriority::Urgent])),
                $this->ticketTile($user, $perimeter, 'teamUnassignedTickets', new TicketListFilters(view: TicketListView::Unassigned, statuses: $open)),
            ];
        }

        $everything = $perimeter->globalFor(Permission::TicketsViewAll) ? TicketListView::All : TicketListView::Perimeter;

        return [
            $this->conversationTile($user, $perimeter, 'openConversations', new ConversationFilters(status: ConversationStatus::Open)),
            $this->conversationTile($user, $perimeter, 'unassignedConversations', new ConversationFilters(unassigned: true)),
            $this->conversationTile($user, $perimeter, 'urgentConversations', new ConversationFilters(status: ConversationStatus::Open, priorities: [ConversationPriority::Urgent])),
            $this->ticketTile($user, $perimeter, 'openTickets', new TicketListFilters(view: $everything, statuses: $open)),
        ];
    }

    /**
     * @return array{key: string, count: int, url: string}
     */
    private function conversationTile(User $user, Perimeter $perimeter, string $key, ConversationFilters $filters): array
    {
        return [
            'key' => $key,
            'count' => $this->conversations->query($user, $filters, $perimeter)->count(),
            'url' => route('conversations.index', $filters->toQuery()),
        ];
    }

    /**
     * @return array{key: string, count: int, url: string}
     */
    private function ticketTile(User $user, Perimeter $perimeter, string $key, TicketListFilters $filters): array
    {
        return [
            'key' => $key,
            'count' => $this->tickets->query($user, $perimeter, $filters)->count(),
            'url' => route('tickets.index', $filters->toQuery()),
        ];
    }

    /**
     * Listes de travail, nulles en lecture seule : qui ne peut ni répondre ni
     * changer le statut d'un ticket (Q78). Une liste nulle ne s'affiche pas.
     *
     * @return array<string, mixed>|null
     */
    private function lists(User $user, Perimeter $perimeter): ?array
    {
        $canReply = $user->hasPermission(Permission::MessagesReply);

        if (! $canReply && ! $user->hasPermission(Permission::TicketsChangeStatus)) {
            return null;
        }

        $open = TicketStatus::open();
        $mine = new TicketListFilters(statuses: $open);
        $requested = new TicketListFilters(view: TicketListView::Requested, statuses: $open);
        $free = new TicketListFilters(view: TicketListView::Unassigned, statuses: $open);

        return [
            'tasks' => $this->ticketList($user, $perimeter, $this->tickets->query($user, $perimeter, $mine), $mine),
            'conversations' => $canReply ? $this->conversationList($user, $perimeter) : null,
            'requests' => $this->ticketList($user, $perimeter, $this->tickets->confidedToOthers($user, $perimeter, $requested), $requested),
            // « Non affectés dans mon équipe » : seulement à qui ne voit pas les conversations (Q78).
            'unassigned' => $user->hasPermission(Permission::ConversationsView) ? null : [
                ...$this->ticketList($user, $perimeter, $this->tickets->query($user, $perimeter, $free), $free),
                'canSelfAssign' => $this->rights->canSelfAssignSomeTicket($user),
            ],
        ];
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return array{total: int, url: string, rows: list<array<string, mixed>>}
     */
    private function ticketList(User $user, Perimeter $perimeter, Builder $query, TicketListFilters $filters): array
    {
        ['total' => $total, 'tickets' => $tickets] = $this->tickets->mostPressing($user, $perimeter, $query, self::ROWS);
        $overdueIds = $this->tickets->overdueIds($user, $perimeter, array_values(array_map(intval(...), $tickets->modelKeys())));

        return [
            'total' => $total,
            'url' => route('tickets.index', $filters->toQuery()),
            'rows' => array_values($tickets->map(fn (Ticket $ticket): array => $this->ticketPresenter->listRow($ticket, in_array($ticket->id, $overdueIds, true)))->all()),
        ];
    }

    /**
     * « Mes conversations » : ouvertes et affectées à l'utilisateur.
     *
     * @return array{total: int, url: string, rows: list<array<string, mixed>>}
     */
    private function conversationList(User $user, Perimeter $perimeter): array
    {
        $filters = new ConversationFilters(agentId: $user->id, status: ConversationStatus::Open);
        ['total' => $total, 'conversations' => $conversations] = $this->conversations->first($user, $filters, $perimeter, self::ROWS);

        return [
            'total' => $total,
            'url' => route('conversations.index', $filters->toQuery()),
            'rows' => array_values($conversations->map(fn (Conversation $conversation): array => $this->conversationPresenter->shortRow($conversation))->all()),
        ];
    }
}
