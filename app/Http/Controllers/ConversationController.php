<?php

namespace App\Http\Controllers;

use App\Domain\Conversations\Actions\MarkConversationRead;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Conversations\Queries\ListConversations;
use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\OutgoingFile;
use App\Domain\Messages\Queries\ConversationThread;
use App\Domain\Realtime\Channels;
use App\Http\Presenters\Conversations\ConversationPresenter;
use App\Http\Presenters\Conversations\MessagePresenter;
use App\Http\Requests\Conversations\ConversationListRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Boîte de conversations (F06) : liste filtrable, fil et contexte sur une même
 * page. La route exige `conversations.view` (403) ; toute lecture passe par
 * `Conversation::visibleTo`, ce qui donne 404 hors périmètre (INV-1).
 *
 * Les props lourdes sont des fonctions : un rechargement partiel du seul fil
 * (`only: ['thread']`) ne lit ni la liste, ni les menus, ni le contexte.
 */
class ConversationController extends Controller
{
    /** Clé d'attribut de requête où se partage le périmètre construit une fois. */
    public const PERIMETER_ATTRIBUTE = 'perimeter';

    public function __construct(
        private readonly ListConversations $list,
        private readonly ConversationPresenter $conversations,
        private readonly MessagePresenter $messages,
    ) {}

    public function index(ConversationListRequest $request): Response
    {
        [$user, $perimeter] = $this->actor($request);

        return Inertia::render('conversations/Index', [
            ...$this->listProps($request, $user, $perimeter),
            'conversation' => null,
            'thread' => null,
        ]);
    }

    public function show(
        ConversationListRequest $request,
        ConversationThread $thread,
        MarkConversationRead $markRead,
        SearchCustomers $search,
        string $conversation,
    ): Response {
        [$user, $perimeter] = $this->actor($request);

        $current = Conversation::query()
            ->visibleTo($user, $perimeter)
            ->with(['chat.participant', 'team:id,name', 'assignedUser:id,name'])
            ->findOrFail($conversation);

        // Avant la liste : la ligne ouverte revient avec zéro non-lu (R27). Un
        // rechargement partiel du temps réel n'est pas une ouverture : il ne
        // remet pas le compteur à zéro (Q49 §4).
        if (! $request->hasHeader('X-Inertia-Partial-Component')) {
            $markRead->handle($current);
        }

        $blocks = $request->threadBlocks();

        return Inertia::render('conversations/Index', [
            ...$this->listProps($request, $user, $perimeter),
            'conversation' => fn (): array => $this->conversations->detail($current, $user),
            'thread' => function () use ($thread, $user, $current, $blocks, $perimeter): array {
                $window = $thread->handle($user, $current, $blocks, $perimeter);

                return [
                    'messages' => $window['messages']->map(fn ($message): array => $this->messages->present($message))->all(),
                    'hasPrevious' => $window['hasPrevious'],
                    'blocks' => $blocks,
                ];
            },
            // Canal du fil ouvert (Q49 §1) : le navigateur s'y abonne, le serveur l'autorise par la policy.
            'conversationChannel' => Channels::conversation($current->id),
            // Fiches proposées par « Lier à un client » (Q54 §3) : lues seulement à la demande.
            'customerOptions' => Inertia::optional(fn (): array => $user->hasPermission(Permission::CustomersManage)
                ? $search->handle($request->query('recherche_client'))
                : []),
            // Limites du fichier joint à une réponse : le composeur refuse dès la sélection (Q48 §2, §10).
            'attachmentRules' => ['maxSizeMb' => Attachment::maxSizeMb(), 'accept' => OutgoingFile::acceptAttribute()],
        ]);
    }

    /**
     * L'utilisateur et son périmètre, construit une fois par requête et
     * partagé avec le compteur de navigation.
     *
     * @return array{0: User, 1: Perimeter}
     */
    private function actor(ConversationListRequest $request): array
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $perimeter = Perimeter::for($user);
        $request->attributes->set(self::PERIMETER_ATTRIBUTE, $perimeter);

        return [$user, $perimeter];
    }

    /**
     * @return array<string, mixed>
     */
    private function listProps(ConversationListRequest $request, User $user, Perimeter $perimeter): array
    {
        $filters = $request->filters();

        return [
            'conversations' => function () use ($request, $user, $perimeter, $filters): array {
                $page = $this->list->handle($user, $filters, $perimeter);

                // Une page au-delà de la dernière (filtre resserré, lien ancien)
                // ne doit pas faire croire à une liste vide : dernière page.
                if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
                    $query = $filters->toQuery() + ($page->lastPage() > 1 ? ['page' => $page->lastPage()] : []);

                    throw new HttpResponseException(redirect()->to($request->url().($query === [] ? '' : '?'.http_build_query($query))));
                }

                return $this->conversations->page($page);
            },
            'filters' => fn (): array => $this->conversations->filters($filters),
            'filterOptions' => fn (): array => $this->list->filterOptions($user, $perimeter),
        ];
    }
}
