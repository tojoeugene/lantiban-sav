<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\AssignmentRights;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Models\Ticket;
use App\Http\Requests\Tickets\AssignTicketRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Affectation d'un ticket (F11, Q61, Q71) : « Affecter », « Réaffecter » et
 * « M'affecter ». Toute écriture passe par `AssignmentService` (INV-7) ; la
 * confirmation ne part que si quelque chose a changé.
 */
class AssignTicketController extends Controller
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function update(AssignTicketRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $ticket = $request->ticket();
        $team = Team::query()->findOrFail($request->integer('team_id'));
        $assigneeId = $request->input('assigned_user_id') === null ? null : $request->integer('assigned_user_id');

        if ($this->assignments->reassignTicket($user, $ticket, $team, $assigneeId, $request->boolean('only_if_free'))) {
            $this->toast($ticket, $assigneeId === null ? $team->name : (string) User::query()->whereKey($assigneeId)->value('name'));
        }

        return back(fallback: route('tickets.show', $ticket));
    }

    /**
     * L'une des deux permissions de s'affecter un ticket (403), qu'aucun `can:`
     * ne sait dire, puis périmètre (404), puis politique `selfAssign` (403).
     */
    public function self(Request $request, AssignmentRights $rights, string $ticket): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $rights->canSelfAssignSomeTicket($user), 403);

        $target = Ticket::query()->visibleTo($user)->findOrFail($ticket);
        Gate::authorize('selfAssign', $target);

        if ($this->assignments->selfAssignTicket($user, $target)) {
            $this->toast($target, $user->name);
        }

        return back(fallback: route('tickets.show', $target));
    }

    private function toast(Ticket $ticket, string $target): void
    {
        // `finish` : « Hery R. » ne reçoit pas un second point.
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::finish("Ticket {$ticket->ticket_number} affecté à {$target}", '.')]);
    }
}
