<?php

namespace App\Http\Controllers;

use App\Domain\Activity\Queries\SubjectHistory;
use App\Domain\Customers\Queries\RelatedConversations;
use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Perimeter;
use App\Domain\Tags\Queries\ElementTags;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Http\Presenters\Customers\CustomerHistoryPresenter;
use App\Http\Presenters\Customers\CustomerPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fiche participant Telegram (F12, Q50 §6, Q54 §5), visible de tout
 * utilisateur connecté. Les conversations liées restent limitées au périmètre.
 * `customerOptions` : fiches proposées par le dialogue « Lier à un client »,
 * lues seulement à la demande (rechargement partiel).
 */
class ParticipantController extends Controller
{
    public function __construct(private readonly CustomerPresenter $presenter) {}

    public function show(
        Request $request,
        RelatedConversations $related,
        SearchCustomers $search,
        ElementTags $elementTags,
        SubjectHistory $history,
        CustomerHistoryPresenter $historyPresenter,
        TelegramParticipant $participant,
    ): Response {
        $user = $request->user();
        abort_if($user === null, 403);

        $canManage = $user->hasPermission(Permission::CustomersManage);

        return Inertia::render('participants/Show', [
            'participant' => $this->presenter->participant($participant),
            'customers' => $this->presenter->linkedCustomers($participant),
            'groups' => $this->presenter->groups($participant),
            'conversations' => $this->presenter->conversations(
                $related->handle($user, Perimeter::for($user), [$participant->id]),
            ),
            'can' => ['manage' => $canManage],
            'tags' => fn (): array => $elementTags->handle($participant),
            // Seulement les lignes dont la fiche participant est le sujet (Q76).
            'history' => fn (): array => $historyPresenter->present($history->handle($participant)),
            'customerOptions' => Inertia::optional(fn (): array => $canManage
                ? $search->handle($request->query('recherche_client'))
                : []),
        ]);
    }
}
