<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\Permission;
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
            'app' => [
                'displayTimezone' => config('sav.display_timezone'),
            ],
        ];
    }
}
