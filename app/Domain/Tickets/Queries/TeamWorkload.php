<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Conversations\Queries\ListConversations;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketPriority;
use App\Domain\Tickets\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Charge d'une équipe (F17, Q22, Q69, Q79) : une ligne par membre, comptée par
 * les requêtes des listes (AD-14). Un objet de filtres sans agent donne le
 * compte groupé par responsable ; le même objet avec l'agent donne la liste
 * qu'ouvre le nombre. Quatre requêtes groupées, quel que soit le nombre de
 * membres.
 */
class TeamWorkload
{
    /** Compte désactivé qui garde des éléments en cours (Q69). */
    public const DISABLED = 'disabled';

    /** Compte actif retiré de l'équipe qui garde des éléments en cours (Q69). */
    public const FORMER = 'former';

    public function __construct(
        private readonly ListTickets $tickets,
        private readonly ListConversations $conversations,
    ) {}

    /**
     * Membres actifs par nom, puis tout autre compte qui garde une conversation
     * ouverte ou un ticket en cours de l'équipe, dans le même ordre.
     * `conversations` est nul pour qui ne peut pas répondre (Q69, Q79 §4).
     *
     * @return list<array{
     *     member: User,
     *     state: string|null,
     *     counts: array<string, array{count: int, filters: TicketListFilters|ConversationFilters}|null>
     * }>
     */
    public function rows(User $viewer, Perimeter $perimeter, Team $team): array
    {
        $view = $perimeter->globalFor(Permission::TicketsViewAll) ? TicketListView::All : TicketListView::Team;
        $inProgress = new TicketListFilters(view: $view, statuses: TicketStatus::open(), teamId: $team->id);
        $columns = [
            'new' => new TicketListFilters(view: $view, statuses: [TicketStatus::New], teamId: $team->id),
            'open' => new TicketListFilters(view: $view, statuses: [TicketStatus::Open], teamId: $team->id),
            'pending' => new TicketListFilters(view: $view, statuses: [TicketStatus::Pending], teamId: $team->id),
            'pressing' => new TicketListFilters(view: $view, statuses: TicketStatus::open(), priorities: [TicketPriority::High, TicketPriority::Urgent], teamId: $team->id),
            'overdue' => new TicketListFilters(view: $view, statuses: TicketStatus::open(), teamId: $team->id, overdue: true),
            'total' => $inProgress,
        ];
        $openConversations = new ConversationFilters(teamId: $team->id, status: ConversationStatus::Open);

        $byStatus = $this->ticketsByStatus($viewer, $perimeter, $inProgress);
        $pressing = $this->countByAssignee($this->tickets->query($viewer, $perimeter, $columns['pressing']), 'tickets');
        $overdue = $this->countByAssignee($this->tickets->query($viewer, $perimeter, $columns['overdue']), 'tickets');
        $conversations = $this->countByAssignee($this->conversations->query($viewer, $openConversations, $perimeter), 'conversations');

        $rows = [];

        foreach ($this->accounts($team, array_keys($byStatus + $conversations)) as ['member' => $member, 'state' => $state]) {
            $statuses = $byStatus[$member->id] ?? [];
            $counts = [
                'new' => $statuses[TicketStatus::New->value] ?? 0,
                'open' => $statuses[TicketStatus::Open->value] ?? 0,
                'pending' => $statuses[TicketStatus::Pending->value] ?? 0,
                'pressing' => $pressing[$member->id] ?? 0,
                'overdue' => $overdue[$member->id] ?? 0,
                'total' => array_sum($statuses),
            ];

            $cells = [
                'conversations' => $member->hasPermission(Permission::MessagesReply)
                    ? [
                        'count' => $conversations[$member->id] ?? 0,
                        'filters' => new ConversationFilters(teamId: $team->id, agentId: $member->id, status: ConversationStatus::Open),
                    ]
                    : null,
            ];

            foreach ($columns as $key => $column) {
                $cells[$key] = ['count' => $counts[$key], 'filters' => $column->with($team->id, $member->id)];
            }

            $rows[] = ['member' => $member, 'state' => $state, 'counts' => $cells];
        }

        return $rows;
    }

    /**
     * Comptes des lignes, rôle chargé une fois.
     *
     * @param  list<int>  $holderIds  responsables d'au moins un élément en cours de l'équipe
     * @return list<array{member: User, state: string|null}>
     */
    private function accounts(Team $team, array $holderIds): array
    {
        $activeIds = array_map(intval(...), $team->activeMembers()->pluck('users.id')->all());
        $accounts = User::query()
            ->with('role')
            ->whereKey(array_values(array_unique([...$activeIds, ...$holderIds])))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $members = [];
        $others = [];

        foreach ($accounts as $account) {
            if (in_array($account->id, $activeIds, true)) {
                $members[] = ['member' => $account, 'state' => null];
            } else {
                // Désactivé, encore membre ou non (Q79 §5).
                $others[] = ['member' => $account, 'state' => $account->is_active ? self::FORMER : self::DISABLED];
            }
        }

        return [...$members, ...$others];
    }

    /**
     * Tickets en cours de l'équipe par responsable puis par statut.
     *
     * @return array<int, array<string, int>>
     */
    private function ticketsByStatus(User $viewer, Perimeter $perimeter, TicketListFilters $filters): array
    {
        $counts = [];
        $lines = $this->tickets->query($viewer, $perimeter, $filters)
            ->toBase()
            ->whereNotNull('tickets.assigned_user_id')
            ->groupBy('tickets.assigned_user_id', 'tickets.status')
            ->selectRaw('tickets.assigned_user_id as holder, tickets.status as status, count(*) as total')
            ->get();

        foreach ($lines as $line) {
            $counts[(int) $line->holder][(string) $line->status] = (int) $line->total;
        }

        return $counts;
    }

    /**
     * @param  Builder<covariant Model>  $query  requête d'une liste
     * @param  literal-string  $table
     * @return array<int, int> nombre par responsable
     */
    private function countByAssignee(Builder $query, string $table): array
    {
        $counts = [];
        $lines = $query
            ->toBase()
            ->whereNotNull("{$table}.assigned_user_id")
            ->groupBy("{$table}.assigned_user_id")
            ->selectRaw("{$table}.assigned_user_id as holder, count(*) as total")
            ->get();

        foreach ($lines as $line) {
            $counts[(int) $line->holder] = (int) $line->total;
        }

        return $counts;
    }
}
