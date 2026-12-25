<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Mentions\Actions\RecordMentions;
use App\Domain\Mentions\MentionedColleague;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Events\NoteAdded;
use App\Domain\Messages\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une note interne (F08, R09) : un message `internal` sans statut
 * d'envoi, la ligne d'historique et ses mentions, dans une seule transaction.
 * Elle ne touche ni la conversation (non-lus, dernier message, statut), ni la file, ni
 * Telegram : la direction est écrite ici, jamais lue d'une saisie (INV-2).
 */
class AddInternalNote
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly RecordMentions $mentions,
    ) {}

    /**
     * @param  list<MentionedColleague>  $mentions
     */
    public function handle(User $author, Conversation $conversation, string $content, array $mentions = []): Message
    {
        return DB::transaction(function () use ($author, $conversation, $content, $mentions): Message {
            $message = Message::query()->forceCreate([
                'conversation_id' => $conversation->id,
                'telegram_chat_id' => $conversation->telegram_chat_id,
                'sender_user_id' => $author->id,
                'direction' => MessageDirection::Internal,
                'message_type' => MessageType::Text,
                'content' => $content,
            ]);

            // Le texte de la note n'entre jamais dans l'historique (AD-12).
            $this->activity->record($author, ActivityAction::NoteAdded, $message, ['conversation_id' => $conversation->id]);

            $this->mentions->onMessage($author->id, $message->id, $conversation->id, $content, $mentions);

            NoteAdded::dispatch($message->id, $conversation->id);

            return $message;
        });
    }
}
