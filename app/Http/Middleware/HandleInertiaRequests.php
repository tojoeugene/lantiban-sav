<?php

namespace App\Http\Middleware;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Notifications\Queries\ListNotifications;
use App\Domain\Realtime\Channels;
use App\Domain\Tags\Queries\ListTags;
use App\Domain\Teams\Models\Team;
use App\Domain\Tickets\Queries\ListTickets;
use App\Http\Controllers\ConversationController;
use App\Http\Presenters\Notifications\NotificationPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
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
                    ? Conversation::query()->visibleTo($user, $this->perimeterOf($user, $request))->open()->count()
                    : null,
                // Tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable (Q59), nul sans permission de lecture.
                'openTickets' => fn (): ?int => $user !== null && $user->hasPermission(Permission::TicketsView)
                    ? app(ListTickets::class)->openCount($user, $this->perimeterOf($user, $request))
                    : null,
                // Point « non lues » sur « Notifications » (Q62).
                'hasUnreadNotifications' => fn (): bool => $user !== null && app(ListNotifications::class)->hasUnread($user),
            ],
            // Les 10 dernières, chargées à l'ouverture de la cloche seulement (Q72 §7).
            'notificationBell' => Inertia::optional(fn (): array => $user === null ? [] : app(NotificationPresenter::class)->present(
                app(ListNotifications::class)->bell($user),
                $user,
                $this->perimeterOf($user, $request),
            )),
            // Tags proposés par le menu « + Tag » et le dialogue « Nouveau ticket » :
            // lus à la demande, vides sans la permission de les appliquer.
            'tagOptions' => Inertia::optional(fn (): array => $user !== null && $user->can(Permission::TagsApply->value)
                ? app(ListTags::class)->options()
                : []),
            // Canaux temps réel à écouter (Q49 §1), nul hors connexion. Le serveur
            // les autorise de nouveau à l'abonnement : cette liste ne donne aucun droit.
            'realtime' => fn (): ?array => $user === null ? null : [
                'user' => Channels::user($user->id),
                'conversations' => array_map(
                    Channels::teamConversations(...),
                    $this->followedTeamIds($user, $request, Permission::ConversationsViewAll, Permission::ConversationsView),
                ),
                // Conversations sans équipe : l'accès global seul les suit (Q49 §13).
                'unrouted' => $this->perimeterOf($user, $request)->globalFor(Permission::ConversationsViewAll)
                    ? Channels::unrouted()
                    : null,
                // Listes de tickets suivies, une par équipe (Q63 §1).
                'tickets' => array_map(
                    Channels::teamTickets(...),
                    $this->followedTeamIds($user, $request, Permission::TicketsViewAll, Permission::TicketsView),
                ),
            ],
            'app' => [
                'displayTimezone' => config('sav.display_timezone'),
            ],
        ];
    }

    /**
     * Périmètre déjà construit pour la requête, sinon un neuf, gardé pour les
     * autres props partagées.
     */
    private function perimeterOf(User $user, Request $request): Perimeter
    {
        $perimeter = $request->attributes->get(ConversationController::PERIMETER_ATTRIBUTE);

        if (! $perimeter instanceof Perimeter) {
            $perimeter = Perimeter::for($user);
            $request->attributes->set(ConversationController::PERIMETER_ATTRIBUTE, $perimeter);
        }

        return $perimeter;
    }

    /**
     * Équipes dont une liste (conversations ou tickets) se suit en direct :
     * toutes avec la permission `*.view_all`, sinon celles de l'utilisateur
     * avec la permission de lecture, sinon aucune.
     *
     * @return list<int>
     */
    private function followedTeamIds(User $user, Request $request, Permission $viewAll, Permission $view): array
    {
        $perimeter = $this->perimeterOf($user, $request);

        if ($perimeter->globalFor($viewAll)) {
            return array_values(array_map(intval(...), Team::query()->orderBy('id')->pluck('id')->all()));
        }

        if (! $user->hasPermission($view)) {
            return [];
        }

        $ids = $perimeter->teamIds();
        sort($ids);

        return $ids;
    }
}
