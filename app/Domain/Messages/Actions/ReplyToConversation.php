<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Activity\ActivityLogger;
use App\Domain\Activity\Enums\ActivityAction;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Models\User;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Enums\MessageType;
use App\Domain\Messages\Enums\SendStatus;
use App\Domain\Messages\Models\Message;
use App\Jobs\Telegram\SendPendingMessages;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre la réponse d'un agent (F07, R10) : un message sortant `pending`,
 * les non-lus à zéro, la date du dernier message et la ligne d'historique, dans
 * une seule transaction. L'envoi part après la validation, par la file du chat.
 * Le statut de la conversation ne change pas : seul un message entrant la
 * rouvre (Q41 §5).
 */
class ReplyToConversation
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $author, Conversation $conversation, string $content, ?Message $replyTo): Message
    {
        $message = DB::transaction(function () use ($author, $conversation, $content, $replyTo): Message {
            $message = Message::query()->forceCreate([
                'conversation_id' => $conversation->id,
                'telegram_chat_id' => $conversation->telegram_chat_id,
                'sender_user_id' => $author->id,
                'direction' => MessageDirection::Outgoing,
                'message_type' => MessageType::Text,
                'content' => $content,
                'reply_to_message_id' => $replyTo?->id,
                'send_status' => SendStatus::Pending,
            ]);

            // La date du dernier message est la date d'enregistrement de la réponse (Q41 §6).
            Conversation::query()
                ->whereKey($conversation->id)
                ->toBase()
                ->update([
                    'unread_count' => 0,
                    'last_message_at' => $message->created_at,
                    'updated_at' => now(),
                ]);

            $this->activity->record($author, ActivityAction::MessageSent, $message, ['conversation_id' => $conversation->id]);

            return $message;
        });

        SendPendingMessages::dispatchFor($message);

        return $message;
    }
}
