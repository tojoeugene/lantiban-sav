<?php

namespace App\Http\Presenters\Conversations;

use App\Domain\Customers\Models\Customer;
use App\Domain\Mentions\Models\Mention;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendFailure;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Tickets\Models\Ticket;

/**
 * Message du fil tel que le frontend le reçoit : un tableau explicite, jamais
 * le modèle (INV-4) ; ni `raw_payload`, ni référence Telegram, ni chemin de
 * fichier. Dates en ISO 8601 UTC (INV-5).
 */
class MessagePresenter
{
    /**
     * @param  list<Ticket>  $tickets  pastilles : tickets visibles liés au message (Q56 §6)
     * @return array{
     *     id: int, direction: string, type: string, author: string, sentAt: string, editedAt: string|null,
     *     content: string|null, notice: string|null,
     *     mentions: list<array{offset: int, length: int}>,
     *     sendStatus: string|null, sendError: string|null, retryable: bool, quotable: bool,
     *     replyTo: array{author: string, excerpt: string}|null,
     *     tickets: list<array{id: int, number: string, status: string}>,
     *     senderCustomers: list<array{id: int, name: string}>,
     *     attachments: list<array{id: int, status: string, name: string|null, mimeType: string|null, size: int|null, previewable: bool, notice: string|null}>
     * }
     */
    public function present(Message $message, array $tickets = []): array
    {
        $content = $this->content($message);

        return [
            'id' => $message->id,
            'direction' => $message->direction->value,
            'type' => $message->message_type->value,
            'author' => $this->author($message),
            'sentAt' => $message->sentAt()->toIso8601ZuluString(),
            'editedAt' => $message->edited_at?->toIso8601ZuluString(),
            'content' => $content,
            'notice' => $this->notice($message, $content),
            // Place des noms à distinguer, sans le compte mentionné (R18, Q74).
            'mentions' => array_values($message->mentions
                ->map(fn (Mention $mention): array => ['offset' => $mention->offset, 'length' => $mention->length])
                ->all()),
            'sendStatus' => $message->direction === MessageDirection::Outgoing ? $message->send_status?->value : null,
            'sendError' => $this->sendError($message),
            // « Réessayer » n'a pas de sens quand le fichier a disparu du disque : il faut le joindre à une nouvelle réponse (Q48 §6).
            'retryable' => $message->send_failure !== SendFailure::FileMissing,
            // Un message se cite s'il porte un identifiant Telegram : une note ou une réponse en attente non (Q41 §4).
            'quotable' => $message->direction !== MessageDirection::Internal && $message->telegram_message_id !== null,
            'replyTo' => $this->quote($message),
            // Pastilles (Q56 §6) et fiches de l'auteur, pour proposer le client du ticket (Q56 §4).
            'tickets' => array_map(fn (Ticket $ticket): array => [
                'id' => $ticket->id,
                'number' => $ticket->ticket_number,
                'status' => $ticket->status->value,
            ], $tickets),
            'senderCustomers' => $this->senderCustomers($message),
            'attachments' => $this->attachments($message),
        ];
    }

    /**
     * Message lié d'un ticket (Q60 §1) : les seuls champs de lecture, ni statut
     * d'envoi, ni modification, ni pastilles, ni fiches de l'auteur. La
     * citation est celle que la requête a chargée.
     *
     * @return array{
     *     id: int, direction: string, type: string, author: string, sentAt: string,
     *     content: string|null, notice: string|null,
     *     replyTo: array{author: string, excerpt: string}|null,
     *     attachments: list<array{id: int, status: string, name: string|null, mimeType: string|null, size: int|null, previewable: bool, notice: string|null}>
     * }
     */
    public function linked(Message $message): array
    {
        $content = $this->content($message);

        return [
            'id' => $message->id,
            'direction' => $message->direction->value,
            'type' => $message->message_type->value,
            'author' => $this->author($message),
            'sentAt' => $message->sentAt()->toIso8601ZuluString(),
            'content' => $content,
            'notice' => $this->notice($message, $content),
            'replyTo' => $this->quote($message),
            'attachments' => $this->attachments($message),
        ];
    }

    /**
     * Texte du message, nul s'il est blanc.
     */
    private function content(Message $message): ?string
    {
        return trim((string) $message->content) !== '' ? $message->content : null;
    }

    /**
     * @return array{author: string, excerpt: string}|null
     */
    private function quote(Message $message): ?array
    {
        $quoted = $message->replyTo;

        return $quoted === null ? null : [
            'author' => $this->author($quoted),
            'excerpt' => $quoted->preview(),
        ];
    }

    /**
     * @return list<array{id: int, status: string, name: string|null, mimeType: string|null, size: int|null, previewable: bool, notice: string|null}>
     */
    private function attachments(Message $message): array
    {
        return array_values($message->attachments
            ->map(fn (Attachment $attachment): array => [
                'id' => $attachment->id,
                'status' => $attachment->status->value,
                'name' => $attachment->original_name,
                'mimeType' => $attachment->mime_type,
                'size' => $attachment->size,
                'previewable' => $attachment->isPreviewable(),
                'notice' => $this->attachmentNotice($attachment),
            ])
            ->all());
    }

    /**
     * Fiches liées à l'auteur d'un message entrant, par nom : seulement quand
     * elles sont chargées (`sender.customers`), jamais lues ici (Q56 §4).
     *
     * @return list<array{id: int, name: string}>
     */
    private function senderCustomers(Message $message): array
    {
        $sender = $message->sender;

        if ($message->direction !== MessageDirection::Incoming || $sender === null || ! $sender->relationLoaded('customers')) {
            return [];
        }

        return array_values($sender->customers
            ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name])
            ->all());
    }

    /**
     * Auteur d'un message entrant : le participant (Q43 §4) ; d'une réponse ou
     * d'une note : l'utilisateur de l'application (Q44 §4).
     */
    private function author(Message $message): string
    {
        if ($message->direction === MessageDirection::Incoming) {
            return $message->sender === null ? 'Participant inconnu' : $message->sender->displayName();
        }

        return $message->senderUser === null ? 'Utilisateur inconnu' : $message->senderUser->name;
    }

    /**
     * Indication française d'une réponse en échec (Q41 §2, Q45) ; sans motif
     * connu, l'issue est incertaine.
     */
    private function sendError(Message $message): ?string
    {
        if ($message->direction !== MessageDirection::Outgoing || $message->send_status !== SendStatus::Failed) {
            return null;
        }

        return ($message->send_failure ?? SendFailure::Uncertain)->notice($message->error_message);
    }

    /**
     * Texte français d'une pièce jointe non disponible (Q47 §7), nul si le fichier
     * est stocké. Jamais le message d'erreur technique.
     */
    private function attachmentNotice(Attachment $attachment): ?string
    {
        return match ($attachment->status) {
            AttachmentStatus::Stored => null,
            AttachmentStatus::Pending => 'Récupération du fichier…',
            AttachmentStatus::TooLarge => 'Fichier trop volumineux pour être récupéré (limite '.Attachment::maxSizeMb().' Mo).',
            AttachmentStatus::Failed => "Le fichier n'a pas pu être récupéré.",
            AttachmentStatus::Unsupported => 'Fichier non pris en charge. À consulter dans Telegram.',
        };
    }

    /**
     * Mention d'un message sans texte ni fichier (Q42 §7), sinon nulle.
     */
    private function notice(Message $message, ?string $content): ?string
    {
        if ($content !== null || $message->attachments->isNotEmpty()) {
            return null;
        }

        if ($message->message_type === MessageType::Unsupported) {
            return 'Contenu non pris en charge. À consulter dans Telegram.';
        }

        return $message->message_type->label().' · À consulter dans Telegram';
    }
}
