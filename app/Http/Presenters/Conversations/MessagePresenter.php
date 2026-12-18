<?php

namespace App\Http\Presenters\Conversations;

use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;

/**
 * Message du fil tel que le frontend le reçoit : un tableau explicite, jamais
 * le modèle (INV-4) ; ni `raw_payload`, ni référence Telegram, ni chemin de
 * fichier. Dates en ISO 8601 UTC (INV-5).
 */
class MessagePresenter
{
    /**
     * @return array{
     *     id: int, direction: string, type: string, author: string, sentAt: string, editedAt: string|null,
     *     content: string|null, notice: string|null,
     *     replyTo: array{author: string, excerpt: string}|null,
     *     attachments: list<array{id: int, status: string, name: string|null, mimeType: string|null, size: int|null}>
     * }
     */
    public function present(Message $message): array
    {
        $content = trim((string) $message->content) !== '' ? $message->content : null;
        $quoted = $message->replyTo;

        return [
            'id' => $message->id,
            'direction' => $message->direction->value,
            'type' => $message->message_type->value,
            'author' => $this->author($message),
            'sentAt' => $message->sentAt()->toIso8601ZuluString(),
            'editedAt' => $message->edited_at?->toIso8601ZuluString(),
            'content' => $content,
            'notice' => $this->notice($message, $content),
            'replyTo' => $quoted === null ? null : [
                'author' => $this->author($quoted),
                'excerpt' => $quoted->preview(),
            ],
            'attachments' => array_values($message->attachments
                ->map(fn (Attachment $attachment): array => [
                    'id' => $attachment->id,
                    'status' => $attachment->status->value,
                    'name' => $attachment->original_name,
                    'mimeType' => $attachment->mime_type,
                    'size' => $attachment->size,
                ])
                ->all()),
        ];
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
