<?php

namespace App\Http\Presenters\Customers;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Telegram\Enums\ChatMemberStatus;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramChatMember;
use App\Domain\Telegram\Models\TelegramParticipant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Fiches clients et participants telles que le frontend les reçoit : tableaux
 * explicites en camelCase, jamais un modèle entier (INV-4).
 */
class CustomerPresenter
{
    /**
     * @param  LengthAwarePaginator<int, Customer>  $page
     * @return array<string, mixed>
     */
    public function page(LengthAwarePaginator $page): array
    {
        return [
            'data' => array_map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'identitiesCount' => (int) $customer->participants_count,
            ], array_values($page->items())),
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
     * @return array{id: int, name: string, email: string|null, phone: string|null, notes: string|null}
     */
    public function customer(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'notes' => $customer->notes,
        ];
    }

    /**
     * Identités liées à une fiche, triées par nom affiché.
     *
     * @return list<array{id: int, name: string, username: string|null, telegramId: int}>
     */
    public function identities(Customer $customer): array
    {
        return array_values($customer->participants()
            ->get()
            ->sortBy(fn (TelegramParticipant $participant): string => mb_strtolower($participant->displayName()))
            ->map(fn (TelegramParticipant $participant): array => [
                'id' => $participant->id,
                'name' => $participant->displayName(),
                'username' => $participant->username,
                'telegramId' => $participant->telegram_user_id,
            ])
            ->all());
    }

    /**
     * @return array{id: int, telegramId: int, firstName: string|null, lastName: string|null, username: string|null, name: string}
     */
    public function participant(TelegramParticipant $participant): array
    {
        return [
            'id' => $participant->id,
            'telegramId' => $participant->telegram_user_id,
            'firstName' => $participant->first_name,
            'lastName' => $participant->last_name,
            'username' => $participant->username,
            'name' => $participant->displayName(),
        ];
    }

    /**
     * Fiches liées à un participant, triées par nom (Q54 §5).
     *
     * @return list<array{id: int, name: string}>
     */
    public function linkedCustomers(TelegramParticipant $participant): array
    {
        return array_values($participant->customers()
            ->orderByRaw('lower(customers.name)')
            ->orderBy('customers.id')
            ->get(['customers.id', 'customers.name'])
            ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name])
            ->all());
    }

    /**
     * Groupes connus (Q54 §5) : chats de groupe ou de supergroupe où le
     * participant a une ligne de membre, triés par titre. « Parti » : date de
     * départ renseignée, ou statut parti ou exclu.
     *
     * @return list<array{id: int, title: string, left: bool}>
     */
    public function groups(TelegramParticipant $participant): array
    {
        $groups = TelegramChatMember::query()
            ->where('telegram_participant_id', $participant->id)
            ->whereHas('chat', fn ($chat) => $chat->whereIn('type', ['group', 'supergroup']))
            ->with('chat')
            ->get()
            ->map(fn (TelegramChatMember $member): array => [
                'id' => $member->chat->id,
                'title' => $this->chatTitle($member->chat),
                'left' => $member->left_at !== null
                    || in_array($member->status, [ChatMemberStatus::Left, ChatMemberStatus::Kicked], true),
            ])
            ->sortBy(fn (array $group): string => mb_strtolower($group['title']))
            ->all();

        return array_values($groups);
    }

    /**
     * Conversations liées : une ligne par conversation (nom affiché, type,
     * équipe, statut, lien), ou nul sans accès aux conversations.
     *
     * @param  Collection<int, Conversation>|null  $conversations
     * @return list<array<string, mixed>>|null
     */
    public function conversations(?Collection $conversations): ?array
    {
        $rows = $conversations?->map(fn (Conversation $conversation): array => [
            'id' => $conversation->id,
            'title' => $conversation->displayName(),
            'kind' => $conversation->kind()->value,
            'topic' => $conversation->topicLabel(),
            'status' => $conversation->status->value,
            'team' => $conversation->team === null ? null : ['id' => $conversation->team->id, 'name' => $conversation->team->name],
            'assignee' => $conversation->assignedUser === null ? null : ['id' => $conversation->assignedUser->id, 'name' => $conversation->assignedUser->name],
            'lastMessageAt' => $conversation->last_message_at?->toIso8601ZuluString(),
        ])->all();

        return $rows === null ? null : array_values($rows);
    }

    private function chatTitle(TelegramChat $chat): string
    {
        $title = trim((string) $chat->title);

        return $title !== '' ? $title : 'Groupe '.$chat->telegram_chat_id;
    }
}
