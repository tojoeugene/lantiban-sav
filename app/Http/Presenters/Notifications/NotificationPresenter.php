<?php

namespace App\Http\Presenters\Notifications;

use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Perimeter;
use App\Domain\Notifications\Enums\NotificationType;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Support\Collection;

/**
 * Notifications telles que le frontend les reçoit (E05-REQ-17, Q62, Q72). La
 * phrase française est construite ici à partir des identifiants, et l'accès est
 * recalculé à chaque affichage : un élément hors périmètre, un type ou une
 * valeur inconnus ne montrent que le texte générique, sans lien, numéro ni nom.
 * Aucun identifiant d'élément n'est envoyé : le serveur résout la cible à
 * l'ouverture.
 */
class NotificationPresenter
{
    private const HIDDEN = "Cet élément n'est plus accessible.";

    /**
     * Une lecture des tickets, une des conversations et une des auteurs : le
     * nombre de requêtes ne dépend pas du nombre de lignes.
     *
     * @param  Collection<int, Notification>  $rows
     * @return list<array{id: int, text: string, detail: string|null, at: string, unread: bool, canOpen: bool}>
     */
    public function present(Collection $rows, User $user, Perimeter $perimeter): array
    {
        $entries = [];

        foreach ($this->resolve($rows, $user, $perimeter) as [$row, $sentence]) {
            $entries[] = [
                'id' => $row->id,
                'text' => $sentence['text'] ?? self::HIDDEN,
                'detail' => $sentence['detail'] ?? null,
                'at' => $row->created_at->toIso8601ZuluString(),
                'unread' => $row->read_at === null,
                'canOpen' => $sentence !== null,
            ];
        }

        return $entries;
    }

    /**
     * Adresse de l'élément d'une notification, avec les règles de l'affichage ;
     * nulle quand il n'est plus accessible.
     */
    public function target(Notification $notification, User $user, Perimeter $perimeter): ?string
    {
        return $this->resolve(collect([$notification]), $user, $perimeter)[0][1]['url'] ?? null;
    }

    /**
     * Chaque ligne avec sa phrase, ou `null` quand rien ne doit être montré.
     *
     * @param  Collection<int, Notification>  $rows
     * @return list<array{0: Notification, 1: array{text: string, detail: string|null, url: string}|null}>
     */
    private function resolve(Collection $rows, User $user, Perimeter $perimeter): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $ticketIds = [];
        $conversationIds = [];
        $authorIds = [];

        foreach ($rows as $row) {
            $type = NotificationType::tryFrom($row->type);

            if ($type === null) {
                continue;
            }

            $id = $row->data[$type->elementKey()] ?? null;

            if (is_int($id)) {
                $type->concernsConversation() ? $conversationIds[] = $id : $ticketIds[] = $id;
            }

            if (is_int($row->data['by_user_id'] ?? null)) {
                $authorIds[] = $row->data['by_user_id'];
            }
        }

        $tickets = Ticket::query()
            ->visibleTo($user, $perimeter)
            ->whereKey(array_values(array_unique($ticketIds)))
            ->get(['id', 'ticket_number', 'title'])
            ->keyBy('id');
        $conversations = Conversation::query()
            ->visibleTo($user, $perimeter)
            ->with('chat.participant')
            ->whereKey(array_values(array_unique($conversationIds)))
            ->get()
            ->keyBy('id');
        /** @var array<int, string> $authors */
        $authors = User::query()->whereKey(array_values(array_unique($authorIds)))->pluck('name', 'id')->all();

        $resolved = [];

        foreach ($rows as $row) {
            $resolved[] = [$row, $this->sentence($row, $tickets, $conversations, $authors)];
        }

        return $resolved;
    }

    /**
     * @param  Collection<int|string, Ticket>  $tickets
     * @param  Collection<int|string, Conversation>  $conversations
     * @param  array<int, string>  $authors
     * @return array{text: string, detail: string|null, url: string}|null
     */
    private function sentence(Notification $row, Collection $tickets, Collection $conversations, array $authors): ?array
    {
        $type = NotificationType::tryFrom($row->type);

        if ($type === null) {
            return null;
        }

        $author = $authors[(int) ($row->data['by_user_id'] ?? 0)] ?? null;
        $id = (int) ($row->data[$type->elementKey()] ?? 0);

        if ($author === null) {
            return null;
        }

        if ($type->concernsConversation()) {
            $conversation = $conversations->get($id);

            if ($conversation === null) {
                return null;
            }

            $name = $conversation->displayName();
            $text = match ($type) {
                NotificationType::ConversationAssigned => "{$author} vous a affecté la conversation {$name}",
                NotificationType::ConversationUnassigned => "{$author} vous a retiré la conversation {$name}",
                NotificationType::ConversationMentioned => "{$author} vous mentionne dans une note de la conversation {$name}",
                default => null,
            };

            return $text === null ? null : [
                'text' => $text,
                'detail' => $conversation->topicLabel(),
                'url' => route('conversations.show', $conversation->id),
            ];
        }

        $ticket = $tickets->get($id);

        if ($ticket === null) {
            return null;
        }

        $text = match ($type) {
            NotificationType::TicketAssigned => "{$author} vous a affecté le ticket {$ticket->ticket_number}",
            NotificationType::TicketUnassigned => "{$author} vous a retiré le ticket {$ticket->ticket_number}",
            NotificationType::TicketStatusChanged => $this->statusChanged($row, $author, $ticket),
            NotificationType::TicketMentioned => "{$author} vous mentionne dans un commentaire du ticket {$ticket->ticket_number}",
            default => null,
        };

        return $text === null ? null : [
            'text' => $text,
            'detail' => $ticket->title,
            'url' => route('tickets.show', $ticket->id),
        ];
    }

    private function statusChanged(Notification $row, string $author, Ticket $ticket): ?string
    {
        $from = TicketStatus::tryFrom((string) ($row->data['from'] ?? ''));
        $to = TicketStatus::tryFrom((string) ($row->data['to'] ?? ''));

        return $from === null || $to === null
            ? null
            : "{$author} a changé le statut du ticket {$ticket->ticket_number} de {$from->label()} à {$to->label()}";
    }
}
