<?php

namespace App\Domain\Conversations\Actions;

use App\Domain\Conversations\Enums\ConversationPriority;
use App\Domain\Conversations\Enums\ConversationStatus;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Telegram\Models\TelegramBot;
use App\Domain\Telegram\Models\TelegramChat;

/**
 * Retrouve ou crée la conversation d'un chat : une par discussion privée ou
 * groupe sans sujet (`$threadId` nul), une par sujet d'un groupe à sujets
 * (E02-REQ-27). Une nouvelle conversation est ouverte, de priorité normale,
 * non affectée, dans l'équipe par défaut du bot (R26). À appeler dans la
 * transaction du traitement de l'update, sous le verrou du chat.
 */
class FindOrCreateConversation
{
    public function handle(TelegramBot $bot, TelegramChat $chat, ?int $threadId): Conversation
    {
        return Conversation::query()->lockForUpdate()->firstOrCreate(
            ['telegram_chat_id' => $chat->id, 'telegram_message_thread_id' => $threadId],
            [
                'team_id' => $bot->default_team_id,
                'status' => ConversationStatus::Open,
                'priority' => ConversationPriority::Normal,
                'unread_count' => 0,
            ],
        );
    }
}
