<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\AssignmentService;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Http\Requests\Conversations\AssignConversationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Affectation d'une conversation (F11, Q61, Q70) : « Affecter » et
 * « M'affecter ». Toute écriture passe par `AssignmentService` (INV-7) ; la
 * confirmation ne part que si quelque chose a changé.
 */
class AssignConversationController extends Controller
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function update(AssignConversationRequest $request, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $team = Team::query()->findOrFail($request->integer('team_id'));
        $assigneeId = $request->input('assigned_user_id') === null ? null : $request->integer('assigned_user_id');

        if ($this->assignments->assignConversation($user, $request->conversation(), $team, $assigneeId)) {
            $this->toast($assigneeId === null ? $team->name : (string) User::query()->whereKey($assigneeId)->value('name'));
        }

        return back(fallback: route('conversations.show', $conversation));
    }

    /**
     * La route exige `conversations.self_assign` (403), puis périmètre (404),
     * puis politique `selfAssign` (403).
     */
    public function self(Request $request, string $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $target = Conversation::query()->visibleTo($user)->findOrFail($conversation);
        Gate::authorize('selfAssign', $target);

        if ($this->assignments->selfAssignConversation($user, $target)) {
            $this->toast($user->name);
        }

        return back(fallback: route('conversations.show', $conversation));
    }

    private function toast(string $target): void
    {
        // `finish` : « Hery R. » ne reçoit pas un second point.
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::finish("Conversation affectée à {$target}", '.')]);
    }
}
