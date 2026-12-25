<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Actions\RecordMentions;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Messages\Enums\AttachmentStatus;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Exceptions\ReplyNotStored;
use App\Domain\Messages\Models\Attachment;
use App\Domain\Messages\Models\Message;
use App\Domain\Messages\OutgoingFile;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Enregistre la réponse d'un agent (F07, R10) : un message sortant `pending`,
 * les non-lus à zéro, la date du dernier message et la ligne d'historique, dans
 * une seule transaction. L'envoi part après la validation, par la file du chat.
 * Le statut de la conversation ne change pas : seul un message entrant la
 * rouvre (Q41 §5).
 *
 * Avec un fichier (Q48), il est d'abord écrit sur le disque privé, puis le
 * message et sa pièce jointe `stored` sont enregistrés dans la même transaction ;
 * si elle échoue, le fichier écrit est effacé. Les mentions de participants
 * (Q65, Q75) sont enregistrées dans la même transaction.
 */
class ReplyToConversation
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly RecordMentions $mentions,
    ) {}

    /**
     * @param  list<MentionedColleague>  $mentions  participants du groupe, déjà vérifiés
     */
    public function handle(User $author, Conversation $conversation, ?string $content, ?Message $replyTo, ?OutgoingFile $file = null, array $mentions = []): Message
    {
        $content = $content === '' ? null : $content;
        $type = $file !== null ? $file->messageType : MessageType::Text;
        $path = $file === null ? null : now('UTC')->format('Y/m').'/'.Str::uuid();

        try {
            if ($file !== null) {
                $this->store($file, (string) $path);
            }

            $message = DB::transaction(function () use ($author, $conversation, $content, $replyTo, $file, $path, $type, $mentions): Message {
                $message = Message::query()->forceCreate([
                    'conversation_id' => $conversation->id,
                    'telegram_chat_id' => $conversation->telegram_chat_id,
                    'sender_user_id' => $author->id,
                    'direction' => MessageDirection::Outgoing,
                    'message_type' => $type,
                    'content' => $content,
                    'reply_to_message_id' => $replyTo?->id,
                    'send_status' => SendStatus::Pending,
                ]);

                if ($file !== null) {
                    Attachment::query()->forceCreate([
                        'message_id' => $message->id,
                        'storage_path' => $path,
                        'original_name' => $file->originalName,
                        'mime_type' => $file->mimeType,
                        'size' => $file->size,
                        'status' => AttachmentStatus::Stored,
                    ]);
                }

                if ($content !== null && $mentions !== []) {
                    $this->mentions->onReply($message->id, $conversation->chat, $content, $mentions);
                }

                // La date du dernier message est la date d'enregistrement de la réponse (Q41 §6).
                Conversation::query()
                    ->whereKey($conversation->id)
                    ->toBase()
                    ->update([
                        'unread_count' => 0,
                        'last_message_at' => $message->created_at,
                        'updated_at' => now(),
                    ]);

                // Ni nom, ni contenu de fichier dans l'historique (Q48 §9).
                $this->activity->record($author, ActivityAction::MessageSent, $message, ['conversation_id' => $conversation->id]);

                return $message;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                $this->discard($path);
            }

            // Les liaisons SQL portent le texte et le nom du fichier : jamais dans une exception reportée.
            throw $e instanceof QueryException ? ReplyNotStored::from($e) : $e;
        }

        SendPendingMessages::dispatchFor($message);

        return $message;
    }

    /**
     * Efface le fichier écrit pour une réponse qui n'a pas été enregistrée. Un échec
     * d'effacement ne masque pas l'erreur d'origine : le fichier orphelin reste sur le disque.
     */
    private function discard(string $path): void
    {
        try {
            Storage::disk('attachments')->delete($path);
        } catch (Throwable) {
            // Rien à ajouter : l'exception d'origine est relancée par l'appelant.
        }
    }

    /**
     * Écrit le fichier téléversé sur le disque privé, en flux.
     */
    private function store(OutgoingFile $file, string $path): void
    {
        $stream = fopen($file->path, 'rb');

        if ($stream === false) {
            throw new \RuntimeException('Outgoing file cannot be read.');
        }

        try {
            Storage::disk('attachments')->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }
    }
}
