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
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Liste des tickets du périmètre (F10, Q53, Q55 §7, Q59) : une vue et des
 * filtres posés sur `Ticket::visibleTo`, du plus récent au plus ancien (date
 * de création, puis identifiant), 50 par page. Le compteur de navigation et le
 * tableau de bord lisent la même requête que la liste (`query`, AD-14).
 */
class ListTickets
{
    public const PER_PAGE = 50;

    /** Relations que lit une ligne de liste (`TicketPresenter::listRow`). */
    private const ROW_RELATIONS = ['team:id,name', 'assignee:id,name', 'customer:id,name', 'requester:id,name'];

    public function __construct(private readonly ListConversations $conversations) {}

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
            // Rien de plus que le périmètre : « Tous » avec l'accès global,
            // « Tout mon périmètre » sinon (Q68).
            TicketListView::Perimeter, TicketListView::All => null,
        };

        if ($filters->statuses !== []) {
            $query->whereIn('tickets.status', array_map(fn (TicketStatus $status): string => $status->value, $filters->statuses));
        }

        if ($filters->priorities !== []) {
            $query->whereIn('tickets.priority', array_map(fn (TicketPriority $priority): string => $priority->value, $filters->priorities));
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
            ->with(self::ROW_RELATIONS)
            ->orderByDesc('tickets.created_at')
            ->orderByDesc('tickets.id')
            ->paginate(self::PER_PAGE)
            ->appends($filters->toQuery());
    }

    /**
     * « Mes demandes » du tableau de bord (Q68) : les tickets de la vue sans
     * responsable ou confiés à quelqu'un d'autre. Une simple inégalité
     * perdrait ceux qui n'ont pas de responsable.
     *
     * @return Builder<Ticket>
     */
    public function confidedToOthers(User $user, Perimeter $perimeter, TicketListFilters $filters): Builder
    {
        return $this->query($user, $perimeter, $filters)
            ->whereRaw('tickets.assigned_user_id IS DISTINCT FROM ?', [$user->id]);
    }

    /**
     * Les premières lignes d'une liste de travail du tableau de bord et leur
     * total (Q68, Q78) : en retard d'abord, puis par priorité décroissante,
     * puis par échéance la plus proche (sans échéance à la fin), puis du plus
     * ancien au plus récent. Sans pagination : `?page` de l'adresse du tableau
     * de bord n'y change rien.
     *
     * @param  Builder<Ticket>  $query  issue de `query` ou de `confidedToOthers`
     * @return array{total: int, tickets: Collection<int, Ticket>}
     */
    public function mostPressing(User $user, Perimeter $perimeter, Builder $query, int $limit): array
    {
        $total = (clone $query)->count();

        // « En retard » reste dans la portée `overdue` (AD-15), lue en sous-requête.
        $overdue = Ticket::query()->visibleTo($user, $perimeter)->overdue()->select('tickets.id');
        // Le rang d'une priorité est sa place dans l'énumération.
        $priorities = array_map(fn (TicketPriority $priority): string => $priority->value, TicketPriority::cases());
        $placeholders = implode(', ', array_fill(0, count($priorities), '?'));

        $tickets = $query
            ->with(self::ROW_RELATIONS)
            // 1 pour un ticket en retard, sinon NULL, que PostgreSQL range à la fin.
            ->orderBy(DB::query()->selectRaw('1')->whereIn('tickets.id', $overdue))
            ->orderByRaw("array_position(ARRAY[{$placeholders}]::text[], tickets.priority::text) DESC", $priorities)
            ->orderByRaw('tickets.due_at ASC NULLS LAST')
            ->orderBy('tickets.created_at')
            ->orderBy('tickets.id')
            ->limit($limit)
            ->get();

        return ['total' => $total, 'tickets' => $tickets];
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
     * désactivés compris, et le compte gardé hors de l'équipe (Q79 §1).
     *
     * @return array{teams: list<array{id: int, name: string}>, agents: list<array{id: int, name: string}>}
     */
    public function filterOptions(?int $teamId, ?int $keptAgentId = null): array
    {
        $teams = Team::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);

        $agents = User::query()
            ->where(fn (Builder $agent) => $agent
                ->whereHas('teams', fn (Builder $team) => $teamId === null ? $team : $team->where('teams.id', $teamId))
                ->when($keptAgentId !== null, fn (Builder $kept) => $kept->orWhere('users.id', $keptAgentId)))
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
    public function resolve(User $user, Perimeter $perimeter, TicketListFilters $filters): array
    {
        $options = $this->filterOptions($filters->teamId, $this->keptAgentId($user, $perimeter, $filters));
        $normalized = $this->normalize($filters, $options);

        // Équipe inconnue : les menus et l'agent se relisent sans elle.
        if ($filters->teamId !== null && $normalized->teamId === null) {
            $options = $this->filterOptions(null);
            $normalized = $this->normalize($filters->with(null, $filters->agentId), $options);
        }

        return [$normalized, $options];
    }

    /**
     * Agent demandé qui reste accepté même hors de l'équipe choisie : il est
     * responsable d'au moins un ticket visible de cette équipe, quel que soit
     * son statut, ou d'une conversation ouverte visible de celle-ci (Q79 §1).
     * Le lien d'un ancien membre ouvre ainsi ses seuls tickets, fût-ce aucun.
     */
    private function keptAgentId(User $user, Perimeter $perimeter, TicketListFilters $filters): ?int
    {
        if ($filters->teamId === null || $filters->agentId === null) {
            return null;
        }

        $openConversations = new ConversationFilters(teamId: $filters->teamId, agentId: $filters->agentId, status: ConversationStatus::Open);

        $holds = Ticket::query()
            ->visibleTo($user, $perimeter)
            ->where('tickets.team_id', $filters->teamId)
            ->where('tickets.assigned_user_id', $filters->agentId)
            ->exists()
            || $this->conversations->query($user, $openConversations, $perimeter)->exists();

        return $holds ? $filters->agentId : null;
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
