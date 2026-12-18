<?php

namespace App\Http\Middleware;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Perimeter;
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
}
