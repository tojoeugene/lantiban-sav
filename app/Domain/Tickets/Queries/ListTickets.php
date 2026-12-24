<?php

namespace App\Domain\Tickets\Queries;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des tickets du périmètre (F10, Q53, Q55 §7, Q59) : une vue et des
 * filtres posés sur `Ticket::visibleTo`, du plus récent au plus ancien (date
 * de création, puis identifiant), 50 par page. Le compteur de navigation lit
 * la même requête que la liste (`query`).
 */
class ListTickets
{
    public const PER_PAGE = 50;

    /**
     * Requête de la vue et des filtres : toujours dans le périmètre (INV-1).
     * Une vue ne filtre jamais les statuts (Q59).
     *
     * @return Builder<Ticket>
     */
    public function query(User $user, Perimeter $perimeter, TicketListFilters $filters): Builder
    {
        $query = Ticket::query()->visibleTo($user, $perimeter);

        match ($filters->view) {
            TicketListView::Mine => $query->where('tickets.assigned_user_id', $user->id),
            TicketListView::Requested => $query->where('tickets.created_by', $user->id),
            TicketListView::Team => $query->whereIn('tickets.team_id', $perimeter->teamIds()),
            TicketListView::Unassigned => $query->whereNull('tickets.assigned_user_id')
                ->when(
                    ! $perimeter->globalFor(Permission::TicketsViewAll),
                    fn (Builder $scoped) => $scoped->whereIn('tickets.team_id', $perimeter->teamIds()),
                ),
            TicketListView::All => null,
        };

        if ($filters->statuses !== []) {
            $query->whereIn('tickets.status', array_map(fn (TicketStatus $status): string => $status->value, $filters->statuses));
        }

        if ($filters->priority !== null) {
            $query->where('tickets.priority', $filters->priority->value);
        }

        if ($filters->teamId !== null) {
            $query->where('tickets.team_id', $filters->teamId);
        }

        if ($filters->agentId !== null) {
            $query->where('tickets.assigned_user_id', $filters->agentId);
        }

        if ($filters->overdue) {
            $query->overdue();
        }

        return $query;
    }

    /**
     * @return LengthAwarePaginator<int, Ticket>
     */
    public function handle(User $user, Perimeter $perimeter, TicketListFilters $filters): LengthAwarePaginator
    {
        return $this->query($user, $perimeter, $filters)
            ->with(['team:id,name', 'assignee:id,name', 'customer:id,name', 'requester:id,name'])
            ->orderByDesc('tickets.created_at')
            ->orderByDesc('tickets.id')
            ->paginate(self::PER_PAGE)
            ->appends($filters->toQuery());
    }

    /**
     * Identifiants, parmi ceux de la page, des tickets « en retard » : une
     * seule requête, par la portée `overdue` (AD-15).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function overdueIds(User $user, Perimeter $perimeter, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(array_map(intval(...), Ticket::query()
            ->visibleTo($user, $perimeter)
            ->whereKey($ids)
            ->overdue()
            ->pluck('tickets.id')
            ->all()));
    }

    /**
     * Contenu des menus « Équipe » et « Agent » (Q59) : toutes les équipes
     * par nom ; les membres de l'équipe choisie, sinon de toutes les équipes,
     * désactivés compris.
     *
     * @return array{teams: list<array{id: int, name: string}>, agents: list<array{id: int, name: string}>}
     */
    public function filterOptions(?int $teamId): array
    {
        $teams = Team::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);

        $agents = User::query()
            ->whereHas('teams', fn (Builder $team) => $teamId === null ? $team : $team->where('teams.id', $teamId))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        return [
            'teams' => array_values($teams->map(fn (Team $team): array => ['id' => $team->id, 'name' => $team->name])->all()),
            'agents' => array_values($agents->map(fn (User $agent): array => ['id' => $agent->id, 'name' => $agent->name])->all()),
        ];
    }

    /**
     * Une équipe ou un agent qui n'est pas proposé par les menus est ignoré (Q59).
     *
     * @param  array{teams: list<array{id: int, name: string}>, agents: list<array{id: int, name: string}>}  $options
     */
    public function normalize(TicketListFilters $filters, array $options): TicketListFilters
    {
        $teamId = $filters->teamId !== null && in_array($filters->teamId, array_column($options['teams'], 'id'), true)
            ? $filters->teamId
            : null;
        $agentId = $filters->agentId !== null && in_array($filters->agentId, array_column($options['agents'], 'id'), true)
            ? $filters->agentId
            : null;

        return $filters->with($teamId, $agentId);
    }

    /**
     * Menus et filtres normalisés ensemble : le menu « Agent » dépend de
     * l'équipe choisie, qui doit d'abord être connue.
     *
     * @return array{0: TicketListFilters, 1: array{teams: list<array{id: int, name: string}>, agents: list<array{id: int, name: string}>}}
     */
    public function resolve(TicketListFilters $filters): array
    {
        $options = $this->filterOptions($filters->teamId);
        $normalized = $this->normalize($filters, $options);

        // Équipe inconnue : les menus et l'agent se relisent sans elle.
        if ($filters->teamId !== null && $normalized->teamId === null) {
            $options = $this->filterOptions(null);
            $normalized = $this->normalize($filters->with(null, $filters->agentId), $options);
        }

        return [$normalized, $options];
    }

    /**
     * Compteur de navigation (Q59) : les tickets nouveaux, ouverts ou en
     * attente dont l'utilisateur est responsable.
     */
    public function openCount(User $user, Perimeter $perimeter): int
    {
        return $this->query($user, $perimeter, new TicketListFilters(view: TicketListView::Mine, statuses: TicketStatus::open()))->count();
    }
}
