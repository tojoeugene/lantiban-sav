<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Notifications\Actions\MarkAllNotificationsRead;
use App\Domain\Notifications\Actions\MarkNotificationRead;
use App\Domain\Notifications\Queries\ListNotifications;
use App\Http\Presenters\Notifications\NotificationPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notifications de l'utilisateur connecté (F15, Q72) : aucune permission
 * particulière, mais chacun ne lit, n'ouvre et ne marque que les siennes. Aucun
 * GET ne marque rien comme lu.
 */
class NotificationController extends Controller
{
    public function __construct(
        private readonly ListNotifications $list,
        private readonly NotificationPresenter $presenter,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $perimeter = Perimeter::for($user);
        // Les props partagées relisent ce périmètre au lieu d'en construire un autre.
        $request->attributes->set(ConversationController::PERIMETER_ATTRIBUTE, $perimeter);

        // La page se lit une fois, et seulement quand la liste est demandée : un
        // rechargement partiel de la cloche ne l'interroge pas.
        $loaded = null;
        $load = function () use (&$loaded, $user): LengthAwarePaginator {
            return $loaded ??= $this->list->page($user);
        };

        // Aux visites complètes seulement : une page au-delà de la dernière ne
        // doit pas faire croire à une liste vide.
        if ($request->header('X-Inertia-Partial-Data') === null) {
            $page = $load();

            if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
                return redirect()->route('notifications.index', $page->lastPage() > 1 ? ['page' => $page->lastPage()] : []);
            }
        }

        return Inertia::render('notifications/Index', [
            'notifications' => function () use ($load, $user, $perimeter): array {
                $page = $load();

                return [
                    'data' => $this->presenter->present(collect($page->items()), $user, $perimeter),
                    'pagination' => [
                        'currentPage' => $page->currentPage(),
                        'lastPage' => $page->lastPage(),
                        'total' => $page->total(),
                        'prevUrl' => $page->previousPageUrl(),
                        'nextUrl' => $page->nextPageUrl(),
                    ],
                ];
            },
        ]);
    }

    public function open(Request $request, MarkNotificationRead $read, string $notification): RedirectResponse
    {
        $user = $this->user($request);
        $found = $this->list->find($user, (int) $notification);
        $read->handle($found);

        // Accès perdu entre l'affichage et le clic : lue, retour à la page (Q72 §6).
        $url = $this->presenter->target($found, $user, Perimeter::for($user));

        return $url === null ? to_route('notifications.index') : redirect()->to($url);
    }

    public function readAll(Request $request, MarkAllNotificationsRead $readAll): RedirectResponse
    {
        $readAll->handle($this->user($request));

        return back(fallback: route('notifications.index'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user;
    }
}
