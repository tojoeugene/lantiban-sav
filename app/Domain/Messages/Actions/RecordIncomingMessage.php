<?php

namespace App\Domain\Messages\Actions;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Messages\Enums\MessageDirection;
use App\Domain\Messages\Events\MessageReceived;
use App\Domain\Messages\Models\Message;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;
use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;

/**
 * Enregistre un message entrant dans la conversation de sa discussion
 * (R11, R14, R25, R26, R27). À appeler dans la transaction du traitement de
 * l'update, sous le verrou du chat.
 */
class RecordIncomingMessage
{
    /**
     * @param  array<string, mixed>  $message  objet `message` de Telegram, déjà validé
     * @param  string|null  $rawJson  le même objet en JSON, tel que reçu (objets vides `{}` conservés)
     * @return Message|null null si le message était déjà enregistré (aucun effet)
     */
    public function handle(TelegramBot $bot, TelegramChat $chat, TelegramParticipant $sender, array $message, ?string $rawJson = null): ?Message
    {
        // Une discussion privée n'a qu'une conversation, sans sujet (E02-REQ-20).
        $conversation = Conversation::query()->lockForUpdate()->firstOrCreate(
            ['telegram_chat_id' => $chat->id, 'telegram_message_thread_id' => null],
            [
                'team_id' => $bot->default_team_id,
                'status' => ConversationStatus::Open,
                'priority' => ConversationPriority::Normal,
                'unread_count' => 0,
            ],
        );

        $telegramMessageId = (int) $message['message_id'];
        $date = CarbonImmutable::createFromTimestampUTC((int) $message['date']);

        $replyTo = $message['reply_to_message']['message_id'] ?? null;
        $replyToId = is_int($replyTo)
            ? Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('telegram_message_id', $replyTo)
                ->value('id')
            : null;

        $text = $message['text'] ?? null;

        $inserted = Message::query()->insertOrIgnore([
            'conversation_id' => $conversation->id,
            'telegram_chat_id' => $chat->id,
            'telegram_message_id' => $telegramMessageId,
            'sender_participant_id' => $sender->id,
            'direction' => MessageDirection::Incoming->value,
            // Transitoire : la story des fichiers remplace `unsupported` par
            // l'enum des types de message.
            'message_type' => is_string($text) ? 'text' : 'unsupported',
            'content' => is_string($text) ? $text : null,
            'reply_to_message_id' => $replyToId,
            'telegram_date' => $date,
            'raw_payload' => $rawJson ?? json_encode($message, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 0) {
            return null;
        }

        $stored = Message::query()
            ->where('telegram_chat_id', $chat->id)
            ->where('telegram_message_id', $telegramMessageId)
            ->firstOrFail();

        // Une seule instruction SQL : compteur, réouverture (R25) et date du
        // dernier message, qui garde la plus récente si les updates arrivent
        // dans le désordre.
        $latest = $conversation->last_message_at !== null && $conversation->last_message_at->greaterThan($date)
            ? $conversation->last_message_at
            : $date;

        $conversation->increment('unread_count', 1, [
            'status' => ConversationStatus::Open,
            'last_message_at' => $latest,
        ]);

        MessageReceived::dispatch($stored->id, $conversation->id);

        return $stored;
    }
}
