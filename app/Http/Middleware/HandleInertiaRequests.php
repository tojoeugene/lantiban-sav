<?php

namespace App\Http\Middleware;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Realtime\Channels;
use App\Domain\Teams\Models\Team;
use App\Http\Controllers\ConversationController;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props partagées (socle d'architecture, « Props partagées Inertia »).
     * L'utilisateur n'expose que des champs choisis, jamais le modèle entier.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'permissions' => $user === null ? [] : array_map(
                    fn (Permission $permission): string => $permission->value,
                    $user->permissions(),
                ),
            ],
            // Conversations ouvertes du périmètre (Q43), nul sans permission de lecture.
            'navigation' => [
                'openConversations' => fn (): ?int => $user !== null && $user->hasPermission(Permission::ConversationsView)
                    ? Conversation::query()->visibleTo($user, $this->sharedPerimeter($request))->open()->count()
                    : null,
            ],
            // Canaux temps réel à écouter (Q49 §1), nul hors connexion. Le serveur
            // les autorise de nouveau à l'abonnement : cette liste ne donne aucun droit.
            'realtime' => fn (): ?array => $user === null ? null : [
                'user' => Channels::user($user->id),
                'conversations' => array_map(
                    Channels::teamConversations(...),
                    $this->conversationTeamIds($user, $request),
                ),
                // Conversations sans équipe : l'accès global seul les suit (Q49 §13).
                'unrouted' => $this->perimeterOf($user, $request)->globalFor(Permission::ConversationsViewAll)
                    ? Channels::unrouted()
                    : null,
            ],
            'app' => [
                'displayTimezone' => config('sav.display_timezone'),
            ],
        ];
    }

    /**
     * Périmètre déjà construit par le contrôleur de la requête, sinon un neuf.
     */
    private function sharedPerimeter(Request $request): ?Perimeter
    {
        $perimeter = $request->attributes->get(ConversationController::PERIMETER_ATTRIBUTE);

        return $perimeter instanceof Perimeter ? $perimeter : null;
    }

    private function perimeterOf(User $user, Request $request): Perimeter
    {
        return $this->sharedPerimeter($request) ?? Perimeter::for($user);
    }

    /**
     * Équipes dont la liste de conversations se suit en direct : toutes avec
     * `conversations.view_all`, sinon celles de l'utilisateur avec
     * `conversations.view`, sinon aucune.
     *
     * @return list<int>
     */
    private function conversationTeamIds(User $user, Request $request): array
    {
        $perimeter = $this->perimeterOf($user, $request);

        if ($perimeter->globalFor(Permission::ConversationsViewAll)) {
            return array_values(array_map(intval(...), Team::query()->orderBy('id')->pluck('id')->all()));
        }

        if (! $user->hasPermission(Permission::ConversationsView)) {
            return [];
        }

        $ids = $perimeter->teamIds();
        sort($ids);

        return $ids;
    }
}
