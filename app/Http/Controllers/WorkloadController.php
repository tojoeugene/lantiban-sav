<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Enums\TicketListView;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Queries\ListTickets;
use App\Domain\Tickets\Queries\TeamWorkload;
use App\Domain\Tickets\Queries\TicketListFilters;
use App\Http\Presenters\Tickets\TicketPresenter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Charge de l'équipe (F17, Q22, Q69, Q79) : une ligne par membre et les tickets
 * sans responsable. La route exige `workload.view` (403) ; l'équipe de l'adresse
 * doit être de celles que l'utilisateur suit (404). L'affectation passe par
 * `AssignTicketController` (INV-7).
 */
class WorkloadController extends Controller
{
    private const ROWS = 50;

    private const KEY_TEAM = 'equipe';

    public function __construct(
        private readonly TeamWorkload $workload,
        private readonly ListTickets $tickets,
        private readonly TicketPresenter $ticketPresenter,
        private readonly AssignmentRights $rights,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $perimeter = Perimeter::for($user);
        // Les compteurs de navigation relisent ce périmètre au lieu d'en construire un autre.
        $request->attributes->set(ConversationController::PERIMETER_ATTRIBUTE, $perimeter);

        $teams = $this->followedTeams($perimeter);
        $team = $this->chosenTeam($request, $teams);

        return Inertia::render('Workload', [
            'teams' => array_values($teams->map(fn (Team $one): array => ['id' => $one->id, 'name' => $one->name])->all()),
            'team' => $team === null ? null : ['id' => $team->id, 'name' => $team->name],
            'members' => fn (): array => $team === null ? [] : $this->members($user, $perimeter, $team),
            'unassigned' => fn (): ?array => $team === null ? null : $this->unassigned($user, $perimeter, $team),
        ]);
    }

    /**
     * Toutes les équipes avec `workload.view_all`, sinon les siennes, par nom.
     *
     * @return Collection<int, Team>
     */
    private function followedTeams(Perimeter $perimeter): Collection
    {
        return Team::query()
            ->when(! $perimeter->globalFor(Permission::WorkloadViewAll), fn ($query) => $query->whereKey($perimeter->teamIds()))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    /**
     * Sans `equipe`, la première par nom ; toute autre valeur que l'identifiant
     * d'une équipe suivie est introuvable (Q79 §7).
     *
     * @param  Collection<int, Team>  $teams
     */
    private function chosenTeam(Request $request, Collection $teams): ?Team
    {
        if (! $request->query->has(self::KEY_TEAM)) {
            return $teams->first();
        }

        $requested = $request->query(self::KEY_TEAM);
        $team = is_string($requested)
            ? $teams->first(fn (Team $one): bool => (string) $one->id === $requested)
            : null;

        abort_if($team === null, 404);

        return $team;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function members(User $user, Perimeter $perimeter, Team $team): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['member']->id,
            'name' => $row['member']->name,
            'role' => $row['member']->role->name->value,
            'state' => $row['state'],
            'counts' => array_map($this->cell(...), $row['counts']),
        ], $this->workload->rows($user, $perimeter, $team));
    }

    /**
     * Un nombre et la liste qui le montre.
     *
     * @param  array{count: int, filters: TicketListFilters|ConversationFilters}|null  $cell
     * @return array{count: int, url: string}|null
     */
    private function cell(?array $cell): ?array
    {
        if ($cell === null) {
            return null;
        }

        $list = $cell['filters'] instanceof ConversationFilters ? 'conversations.index' : 'tickets.index';

        return ['count' => $cell['count'], 'url' => route($list, $cell['filters']->toQuery())];
    }

    /**
     * Tickets en cours sans responsable, dans l'ordre de « Mes tâches » (Q69).
     *
     * @return array{total: int, url: string, rows: list<array<string, mixed>>, canAssign: bool}
     */
    private function unassigned(User $user, Perimeter $perimeter, Team $team): array
    {
        $filters = new TicketListFilters(view: TicketListView::Unassigned, statuses: TicketStatus::open(), teamId: $team->id);
        ['total' => $total, 'tickets' => $tickets] = $this->tickets->mostPressing($user, $perimeter, $this->tickets->query($user, $perimeter, $filters), self::ROWS);
        $overdueIds = $this->tickets->overdueIds($user, $perimeter, array_values(array_map(intval(...), $tickets->modelKeys())));

        return [
            'total' => $total,
            'url' => route('tickets.index', $filters->toQuery()),
            'rows' => array_values($tickets->map(fn (Ticket $ticket): array => $this->ticketPresenter->listRow($ticket, in_array($ticket->id, $overdueIds, true)))->all()),
            'canAssign' => $this->rights->canReassign($user, $team->id, $perimeter),
        ];
    }
}
