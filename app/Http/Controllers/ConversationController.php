<?php

namespace App\Http\Controllers;

use App\Domain\Assignments\Queries\AssignableConversationTeams;
use App\Domain\CannedResponses\Queries\ListCannedResponses;
use App\Domain\Conversations\Actions\MarkConversationRead;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Conversations\Queries\ConversationHistory;
use App\Domain\Conversations\Queries\ListConversations;
use App\Domain\Customers\Queries\SearchCustomers;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Mentions\Queries\MentionableColleagues;
use App\Domain\Mentions\Queries\MentionableParticipants;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\OutgoingFile;
use App\Domain\Messages\Queries\ConversationThread;
use App\Domain\Realtime\Channels;
use App\Domain\Tags\Queries\ElementTags;
use App\Domain\Tickets\Queries\ConversationTickets;
use App\Domain\Tickets\Queries\MessageTickets;
use App\Domain\Tickets\Queries\TicketTeamOptions;
use App\Http\Presenters\Conversations\ConversationHistoryPresenter;
use App\Http\Presenters\Conversations\ConversationPresenter;
use App\Http\Presenters\Conversations\MessagePresenter;
use App\Http\Presenters\Tickets\TicketPresenter;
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
        private readonly TicketPresenter $tickets,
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
        MessageTickets $messageTickets,
        ConversationTickets $conversationTickets,
        TicketTeamOptions $teamOptions,
        AssignableConversationTeams $assignableTeams,
        ConversationHistory $history,
        ConversationHistoryPresenter $historyPresenter,
        MentionableColleagues $mentionable,
        MentionableParticipants $participants,
        ElementTags $elementTags,
        ListCannedResponses $cannedResponses,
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
            'thread' => function () use ($thread, $user, $current, $blocks, $perimeter, $messageTickets): array {
                $window = $thread->handle($user, $current, $blocks, $perimeter);
                $messages = $window['messages'];

                // Fiches de l'auteur (proposition du client, Q56 §4) puis pastilles : une requête chacune, pour tout le fil.
                $messages->loadMissing(['sender.customers' => fn ($customers) => $customers
                    ->select('customers.id', 'customers.name')
                    ->orderByRaw('lower(customers.name)')
                    ->orderBy('customers.id')]);
                $badges = $messageTickets->handle($user, $perimeter, array_values(array_map('intval', $messages->modelKeys())));

                return [
                    'messages' => $messages->map(fn ($message): array => $this->messages->present($message, $badges[$message->id] ?? []))->all(),
                    'hasPrevious' => $window['hasPrevious'],
                    'blocks' => $blocks,
                ];
            },
            // Tags de la conversation ouverte (F13) : jamais diffusés (Q63 §7).
            'tags' => fn (): array => $elementTags->handle($current),
            // Canal du fil ouvert (Q49 §1) : le navigateur s'y abonne, le serveur l'autorise par la policy.
            'conversationChannel' => Channels::conversation($current->id),
            // Tickets visibles de la conversation (Q56 §7) : panneau de contexte et dialogue d'ajout.
            'conversationTickets' => function () use ($user, $perimeter, $current, $conversationTickets): array {
                $found = $conversationTickets->handle($user, $perimeter, $current);

                return [
                    'total' => $found['total'],
                    'data' => array_values($found['tickets']->map(fn ($ticket): array => [
                        'id' => $ticket->id,
                        'number' => $ticket->ticket_number,
                        'title' => $ticket->title,
                        'status' => $ticket->status->value,
                    ])->all()),
                ];
            },
            // Équipes et membres du dialogue « Nouveau ticket » : lus seulement pour qui peut créer (Q56 §4).
            'teamOptions' => fn (): array => $user->can('createTicket', $current)
                ? $this->tickets->teamOptions($teamOptions->handle(), $perimeter->teamIds())
                : [],
            // Équipes et agents du dialogue « Affecter » (Q61) : vides sans le droit d'affecter.
            'assignmentTeams' => fn (): array => $user->can('assign', $current)
                ? $this->tickets->teamOptions($assignableTeams->handle($user), $perimeter->teamIds())
                : [],
            // « Historique » du panneau de contexte (F18, Q61 §8) : phrases construites par le serveur.
            'conversationHistory' => fn (): array => $historyPresenter->present($history->handle($current)),
            // Fiches proposées par « Lier à un client » (Q54 §3) et par le champ Client du ticket (Q55 §2) : lues à la demande.
            'customerOptions' => Inertia::optional(fn (): array => $user->hasPermission(Permission::CustomersManage) || $user->hasPermission(Permission::TicketsCreate)
                ? $search->handle($request->query('recherche_client'))
                : []),
            // Collègues proposés après « @ » dans une note (Q64, Q74) : lus à la demande, vides sans le droit d'en ajouter une.
            'mentionables' => Inertia::optional(fn (): array => $user->can('addNote', $current)
                ? $mentionable->list($user, $current)
                : []),
            // Participants proposés après « @ » dans une réponse (Q65, Q75) : lus à la demande, vides sans le droit de
            // répondre ou en discussion privée.
            'groupMembers' => Inertia::optional(fn (): array => $user->can('reply', $current)
                ? $participants->list($current->chat)
                : []),
            // Réponses prédéfinies du composeur (F16, Q67, Q77) : lues à chaque ouverture du menu, vides sans le droit
            // de répondre ou de les utiliser.
            'cannedResponses' => Inertia::optional(fn (): array => $user->can('reply', $current) && $user->hasPermission(Permission::CannedResponsesUse)
                ? $cannedResponses->handle()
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
