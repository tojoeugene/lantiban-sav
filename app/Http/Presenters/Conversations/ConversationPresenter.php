<?php

namespace App\Http\Presenters\Conversations;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Conversations\Queries\ConversationFilters;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Telegram\Enums\ChatType;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use App\Http\Presenters\Customers\CustomerPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Conversation telle que le frontend la reçoit (liste, détail, filtres) :
 * tableaux explicites en camelCase, jamais un modèle entier (INV-4).
 * Dates en ISO 8601 UTC (INV-5).
 */
class ConversationPresenter
{
    public function __construct(private readonly CustomerPresenter $customers) {}

    /**
     * @return array<string, mixed>
     */
    public function row(Conversation $conversation): array
    {
        $last = $conversation->getRelation('lastMessage');

        return [
            ...$this->summary($conversation),
            'unreadCount' => $conversation->unread_count,
            'lastMessageAt' => $conversation->last_message_at?->toIso8601ZuluString(),
            'lastMessage' => $last === null ? null : ['preview' => $last->preview()],
        ];
    }

    /**
     * Ligne de « Mes conversations » du tableau de bord : sans le dernier message.
     *
     * @return array<string, mixed>
     */
    public function shortRow(Conversation $conversation): array
    {
        return [
            ...$this->summary($conversation),
            'unreadCount' => $conversation->unread_count,
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, Conversation>  $page
     * @return array<string, mixed>
     */
    public function page(LengthAwarePaginator $page): array
    {
        return [
            'data' => array_map(fn (Conversation $conversation): array => $this->row($conversation), array_values($page->items())),
            'pagination' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'prevUrl' => $page->previousPageUrl(),
                'nextUrl' => $page->nextPageUrl(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(ConversationFilters $filters): array
    {
        return [
            'type' => $filters->kind?->value,
            'teamId' => $filters->teamId,
            'agentId' => $filters->agentId,
            'unassigned' => $filters->unassigned,
            'status' => $filters->status?->value,
            'priorities' => array_map(fn (ConversationPriority $priority): string => $priority->value, $filters->priorities),
        ];
    }

    /**
     * Conversation ouverte : ses champs, son contexte Telegram et ce que
     * l'utilisateur peut y faire (R17). Charge le bot et, pour un groupe, ses
     * membres présents (Q44 §4).
     *
     * @return array<string, mixed>
     */
    public function detail(Conversation $conversation, User $user): array
    {
        $chat = $conversation->chat;
        $chat->loadMissing('bot');
        $isPrivate = $chat->type === ChatType::Private;

        $can = [
            'reply' => $user->can('reply', $conversation),
            'addNote' => $user->can('addNote', $conversation),
            'update' => $user->can('update', $conversation),
            // Lier le participant à une fiche client (F12, R17) : permission seule, pas de périmètre.
            'linkCustomer' => $user->hasPermission(Permission::CustomersManage),
            // Créer un ticket ou y ajouter des messages (F09, R17) : permission et périmètre de la conversation.
            'createTicket' => $user->can('createTicket', $conversation),
            'attachMessages' => $user->can('attachMessages', $conversation),
            // Affecter et « M'affecter » (F11, Q61) : indépendants de `update`.
            'assign' => $user->can('assign', $conversation),
            'selfAssign' => $conversation->assigned_user_id === null && $user->can('selfAssign', $conversation),
        ];

        return [
            ...$this->summary($conversation),
            'bot' => ['name' => $chat->bot->name, 'username' => $chat->bot->username],
            'participant' => $isPrivate ? $this->participant($conversation) : null,
            'members' => $isPrivate ? null : $this->members($conversation),
            'readOnly' => ! $can['reply'] && ! $can['addNote'],
            'can' => $can,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'title' => $conversation->displayName(),
            'kind' => $conversation->kind()->value,
            'topic' => $conversation->topicLabel(),
            'status' => $conversation->status->value,
            'priority' => $conversation->priority->value,
            'team' => $conversation->team === null ? null : ['id' => $conversation->team->id, 'name' => $conversation->team->name],
            'assignee' => $conversation->assignedUser === null ? null : ['id' => $conversation->assignedUser->id, 'name' => $conversation->assignedUser->name],
        ];
    }

    /**
     * `id` : la fiche participant (F12) ; nul si la discussion n'a pas de
     * participant enregistré. `customers` : fiches liées, triées par nom.
     *
     * @return array{id: int|null, name: string, username: string|null, telegramId: int, customers: list<array{id: int, name: string}>}
     */
    private function participant(Conversation $conversation): array
    {
        $participant = $conversation->chat->participant;

        return [
            'id' => $participant?->id,
            'name' => $conversation->displayName(),
            'username' => $participant?->username,
            'telegramId' => $participant === null ? $conversation->chat->telegram_chat_id : $participant->telegram_user_id,
            'customers' => $participant === null ? [] : $this->customers->linkedCustomers($participant),
        ];
    }

    /**
     * Membres présents du groupe (sans date de départ), sans le bot, triés par
     * nom affiché (Q44 §4).
     *
     * @return list<array{id: int, name: string, username: string|null}>
     */
    private function members(Conversation $conversation): array
    {
        $chat = $conversation->chat;

        $members = $chat->members()
            ->whereNull('left_at')
            ->with('participant')
            ->get()
            ->map(fn (TelegramChatMember $member): TelegramParticipant => $member->participant)
            ->reject(fn (TelegramParticipant $participant): bool => $participant->telegram_user_id === $chat->bot->telegram_bot_id)
            ->sortBy(fn (TelegramParticipant $participant): string => mb_strtolower($participant->displayName()))
            ->map(fn (TelegramParticipant $participant): array => [
                'id' => $participant->id,
                'name' => $participant->displayName(),
                'username' => $participant->username,
            ])
            ->values()
            ->all();

        return array_values($members);
    }
}
